<?php

namespace Tests\Feature\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadSource;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadImportValidationTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private const HEADER = 'first_name,last_name,email,phone,company_name,title,notes,source,campaign,owner,assigned_to,budget_min,budget_max';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);

        Storage::fake('local');
        LeadSource::query()->firstOrCreate(['name' => 'Website'], ['is_active' => true]);
    }

    /**
     * Build one CSV data row keyed by column name, padded to the header length so a
     * missing cell can never shift the columns behind it.
     *
     * @param  array<string, string>  $cells
     */
    private function row(array $cells, string $header = self::HEADER): string
    {
        $values = [];

        foreach (explode(',', $header) as $column) {
            $values[] = (string) ($cells[$column] ?? '');
        }

        return implode(',', $values);
    }

    /** @param  list<string>  $dataRows */
    private function csv(array $dataRows, string $header = self::HEADER): UploadedFile
    {
        $content = implode("\n", array_merge([$header], $dataRows));

        return UploadedFile::fake()->createWithContent('leads.csv', $content);
    }

    public function test_template_lists_core_columns_and_active_custom_field_keys(): void
    {
        CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Preferred Contact Time',
            'key' => 'preferred_contact_time',
            'field_type' => CustomFieldType::Text,
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($this->crmUser())->get('/crm/leads/import/template');

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('first_name,last_name,email,phone', $content);
        $this->assertStringContainsString('preferred_contact_time', $content);
        $this->assertStringContainsString('Amina,Tesfaye', $content);
    }

    public function test_preview_fails_when_required_columns_are_missing(): void
    {
        $file = $this->csv([$this->row([
            'email' => 'john@example.com',
            'phone' => '+251911000001',
        ], 'email,phone')], 'email,phone');

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, LeadImportBatch::query()->count());
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_preview_buckets_rows_into_valid_errors_and_duplicates(): void
    {
        Lead::factory()->create([
            'email' => 'existing@example.com',
            'phone' => '+251900000001',
        ]);

        $file = $this->csv([
            $this->row(['first_name' => 'Valid', 'last_name' => 'Person', 'email' => 'valid@example.com', 'phone' => '+251911000001', 'company_name' => 'Acme']),
            $this->row(['first_name' => 'No', 'last_name' => 'Contact', 'company_name' => 'Acme']),
            $this->row(['first_name' => 'Bad', 'last_name' => 'Email', 'email' => 'not-an-email', 'company_name' => 'Acme']),
            $this->row(['first_name' => 'Dup', 'last_name' => 'Person', 'email' => 'existing@example.com', 'company_name' => 'Acme']),
            $this->row(['first_name' => 'Dup', 'last_name' => 'Person', 'email' => 'VALID@example.com', 'company_name' => 'Acme']),
        ]);

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(5, $batch->total_rows);
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(2, $batch->error_rows);
        $this->assertSame(2, $batch->duplicate_rows);
        $this->assertSame('previewed', $batch->status);

        $payload = (array) $batch->payload_json;
        $this->assertCount(2, $payload['errors']);
        $this->assertCount(2, $payload['duplicates']);
        $this->assertStringContainsString('email or phone', (string) $payload['errors'][0]['messages'][0]);
        $this->assertStringContainsString('existing@example.com', (string) $payload['duplicates'][0]['reason']);

        // Preview only stages the file; the one valid row is not written to the leads table.
        $this->assertSame(0, Lead::query()->where('email', 'valid@example.com')->count());
    }

    public function test_unknown_headers_are_ignored_but_reported(): void
    {
        $header = self::HEADER.',favorite_color';
        $file = $this->csv([$this->row([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+251911000001',
            'company_name' => 'Acme',
            'favorite_color' => 'skydiving',
        ], $header)], $header);

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();
        $payload = (array) $batch->payload_json;

        $this->assertSame(['favorite_color'], $payload['ignored_columns']);
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(0, $batch->error_rows);
    }

    public function test_unknown_source_and_campaign_values_warn_instead_of_failing(): void
    {
        $file = $this->csv([$this->row([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+251911000001',
            'company_name' => 'Acme',
            'source' => 'Ghost Source',
            'campaign' => 'NOPE CAMPAIGN',
        ])]);

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();
        $payload = (array) $batch->payload_json;

        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(0, $batch->error_rows);
        $this->assertCount(2, $payload['warnings']);
        $this->assertStringContainsString('Unknown source', (string) $payload['warnings'][0]['message']);
        $this->assertStringContainsString('Unknown campaign', (string) $payload['warnings'][1]['message']);
    }

    public function test_budget_max_must_not_be_below_budget_min(): void
    {
        $file = $this->csv([$this->row([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+251911000001',
            'budget_min' => '5000',
            'budget_max' => '1000',
        ])]);

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(1, $batch->error_rows);
        $this->assertSame(0, $batch->valid_rows);
        $payload = (array) $batch->payload_json;
        $this->assertStringContainsString('budget_max', (string) $payload['errors'][0]['messages'][0]);
    }

    public function test_missing_required_custom_field_marks_the_row_as_an_error(): void
    {
        CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Legacy Id',
            'key' => 'legacy_id',
            'field_type' => CustomFieldType::Text,
            'is_required' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $header = self::HEADER.',legacy_id';
        $file = $this->csv([$this->row([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+251911000001',
        ], $header)], $header);

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(1, $batch->error_rows);
        $this->assertSame(0, $batch->valid_rows);
        $payload = (array) $batch->payload_json;
        $this->assertStringContainsString('Legacy Id', (string) $payload['errors'][0]['messages'][0]);
    }

    public function test_invalid_custom_field_date_marks_the_row_as_an_error(): void
    {
        CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Birth Date',
            'key' => 'birth_date',
            'field_type' => CustomFieldType::Date,
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $header = self::HEADER.',birth_date';
        $file = $this->csv([$this->row([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+251911000001',
            'birth_date' => '31/02/2025',
        ], $header)], $header);

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(1, $batch->error_rows);
        $payload = (array) $batch->payload_json;
        $this->assertStringContainsString('YYYY-MM-DD', (string) $payload['errors'][0]['messages'][0]);
    }

    public function test_row_cap_is_enforced(): void
    {
        $header = 'first_name,last_name,email,phone';
        $rows = [];

        for ($i = 0; $i <= 5000; $i++) {
            $rows[] = $this->row([
                'first_name' => "Row{$i}",
                'last_name' => 'Person',
                'email' => "{$i}@example.com",
                'phone' => '+251911000001',
            ], $header);
        }

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $this->csv($rows, $header)])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, LeadImportBatch::query()->count());
    }

    public function test_unsupported_file_type_is_rejected(): void
    {
        $file = UploadedFile::fake()->create('leads.pdf', 10, 'application/pdf');

        $this->actingAs($this->crmUser())
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertSessionHasErrors('file');
    }

    public function test_import_page_loads_for_authorized_users(): void
    {
        $response = $this->actingAs($this->crmUser())->get('/crm/leads/import');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('crm/leads/import/index')
            ->where('activeBatch', null)
            ->has('recentBatches', 0));
    }

    public function test_import_surfaces_require_the_import_permission(): void
    {
        $viewer = $this->userWithPermissions(['crm_leads.view']);

        $this->actingAs($viewer)->get('/crm/leads/import')->assertForbidden();
        $this->actingAs($viewer)->get('/crm/leads/import/template')->assertForbidden();

        $file = $this->csv([$this->row([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+251911000001',
        ])]);

        $this->actingAs($viewer)
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertForbidden();

        $this->assertSame(0, LeadImportBatch::query()->count());
    }
}
