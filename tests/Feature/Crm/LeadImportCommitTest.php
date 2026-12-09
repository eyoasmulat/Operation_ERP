<?php

namespace Tests\Feature\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\Activity;
use App\Models\AutomationExecution;
use App\Models\Contact;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\FollowUpRule;
use App\Models\FollowUpRuleAction;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\LeadImportBatch;
use App\Models\LeadSource;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Crm\LeadIntakeService;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadImportCommitTest extends TestCase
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
     * @param  array<string, string>  $cells
     */
    private function row(array $cells): string
    {
        $values = [];

        foreach (explode(',', self::HEADER) as $column) {
            $values[] = (string) ($cells[$column] ?? '');
        }

        return implode(',', $values);
    }

    /**
     * @param  list<string>  $dataRows
     */
    private function csv(array $dataRows): UploadedFile
    {
        $content = implode("\n", array_merge([self::HEADER], $dataRows));

        return UploadedFile::fake()->createWithContent('leads.csv', $content);
    }

    /**
     * @param  list<string>  $dataRows
     */
    private function previewAndCommit(array $dataRows, User $actor): LeadImportBatch
    {
        $this->actingAs($actor)
            ->post('/crm/leads/import/preview', ['file' => $this->csv($dataRows)])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();

        $this->actingAs($actor)
            ->post("/crm/leads/import/{$batch->id}/commit")
            ->assertRedirect();

        return $batch->fresh();
    }

    public function test_commit_creates_one_new_person_lead_per_valid_row(): void
    {
        $user = $this->crmUser();

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'Abebe', 'last_name' => 'Kebede', 'email' => 'abebe@example.com', 'phone' => '+251911000001', 'company_name' => 'Acme', 'budget_min' => '1000', 'budget_max' => '5000']),
            $this->row(['first_name' => 'Tigist', 'last_name' => 'Alemu', 'email' => 'tigist@example.com', 'phone' => '+251911000002']),
            $this->row(['first_name' => 'Almaz', 'last_name' => 'Bekele', 'phone' => '+251911000003']),
        ], $user);

        $this->assertSame('committed', $batch->status);
        $this->assertSame(3, $batch->created_rows);
        $this->assertSame(0, $batch->error_rows);
        $this->assertSame(0, $batch->duplicate_rows);
        $this->assertNotNull($batch->committed_at);

        $this->assertSame(3, Lead::query()->count());
        $this->assertSame(3, Contact::query()->count());

        $lead = Lead::query()->where('email', 'abebe@example.com')->firstOrFail();
        $this->assertSame('new_person', $lead->raw_intake['entry_mode']);
        $this->assertNotNull($lead->contact_id);
        $this->assertNull($lead->organization_id);
        $this->assertNull($lead->customer_id);
        $this->assertSame($user->id, $lead->owner_id);
        $this->assertSame(1000.0, (float) $lead->budget_min);
        $this->assertSame(5000.0, (float) $lead->budget_max);

        // No created_at column: an import stamps the real import time.
        $this->assertTrue($lead->created_at->isToday());
    }

    public function test_owner_and_assignee_resolve_by_name_or_email_and_ambiguous_names_stay_blank(): void
    {
        $actor = $this->crmUser();
        $named = User::factory()->create(['name' => 'Samira Haile', 'email' => 'samira@example.com']);
        User::factory()->create(['name' => 'John Doe', 'email' => 'john.one@example.com']);
        User::factory()->create(['name' => 'John Doe', 'email' => 'john.two@example.com']);

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'By', 'last_name' => 'Name', 'email' => 'byname@example.com', 'phone' => '+251911000031', 'owner' => 'Samira Haile', 'assigned_to' => 'samira@example.com']),
            $this->row(['first_name' => 'Ambiguous', 'last_name' => 'Owner', 'email' => 'ambiguous@example.com', 'phone' => '+251911000032', 'owner' => 'John Doe']),
            $this->row(['first_name' => 'Unknown', 'last_name' => 'Owner', 'email' => 'unknownowner@example.com', 'phone' => '+251911000033', 'owner' => 'Nobody Real']),
        ], $actor);

        $this->assertSame('committed', $batch->status);
        $this->assertSame(3, $batch->created_rows);

        $byName = Lead::query()->where('email', 'byname@example.com')->firstOrFail();
        $this->assertSame($named->id, $byName->owner_id);
        $this->assertSame($named->id, $byName->assigned_to_id);

        $ambiguous = Lead::query()->where('email', 'ambiguous@example.com')->firstOrFail();
        $this->assertSame($actor->id, $ambiguous->owner_id);
        $this->assertNull($ambiguous->assigned_to_id);

        $unknown = Lead::query()->where('email', 'unknownowner@example.com')->firstOrFail();
        $this->assertSame($actor->id, $unknown->owner_id);

        $warnings = collect($batch->payload_json['warnings'])->pluck('message')->implode("\n");
        $this->assertStringContainsString('matches more than one user', $warnings);
        $this->assertStringContainsString("Unknown owner 'Nobody Real'", $warnings);
    }

    public function test_commit_skips_duplicates_and_writes_a_downloadable_report(): void
    {
        Lead::factory()->create([
            'email' => 'exists@example.com',
            'phone' => '+251900000001',
        ]);

        $user = $this->crmUser();

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'Dup', 'last_name' => 'Person', 'email' => 'exists@example.com']),
            $this->row(['first_name' => 'Fresh', 'last_name' => 'Person', 'email' => 'fresh@example.com', 'phone' => '+251911000009']),
        ], $user);

        $this->assertSame('committed', $batch->status);
        $this->assertSame(1, $batch->created_rows);
        $this->assertSame(1, $batch->duplicate_rows);
        $this->assertSame(0, $batch->error_rows);

        // The duplicate is never written; the pre-existing lead stays untouched.
        $this->assertSame(2, Lead::query()->count());
        $this->assertSame(1, Lead::query()->where('email', 'fresh@example.com')->count());

        $this->assertNotNull($batch->skipped_report_path);
        $report = Storage::disk('local')->get($batch->skipped_report_path);
        $this->assertStringContainsString('row,reason', $report);
        $this->assertStringContainsString('exists@example.com', $report);

        $download = $this->actingAs($user)->get("/crm/leads/import/{$batch->id}/report/skipped");
        $download->assertOk();
        $this->assertStringContainsString('exists@example.com', $download->streamedContent());
    }

    public function test_commit_writes_an_error_report_for_invalid_rows(): void
    {
        $user = $this->crmUser();

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'Bad', 'last_name' => 'Email', 'email' => 'not-an-email']),
            $this->row(['first_name' => 'Good', 'last_name' => 'Person', 'email' => 'good@example.com', 'phone' => '+251911000010']),
        ], $user);

        $this->assertSame('committed', $batch->status);
        $this->assertSame(1, $batch->created_rows);
        $this->assertSame(1, $batch->error_rows);
        $this->assertSame(1, Lead::query()->count());

        $this->assertNotNull($batch->error_report_path);
        $report = Storage::disk('local')->get($batch->error_report_path);
        $this->assertStringContainsString('row,issues', $report);
        $this->assertStringContainsString('not a valid email address', $report);

        $download = $this->actingAs($user)->get("/crm/leads/import/{$batch->id}/report/errors");
        $download->assertOk();
        $this->assertStringContainsString('not a valid email address', $download->streamedContent());
    }

    public function test_commit_auto_assigns_blank_assignees_and_suppresses_assignment_notifications(): void
    {
        config(['crm.assignment.enabled' => true]);
        config(['crm.assignment.strategy' => 'round_robin']);

        $agent = $this->crmUser();
        $importer = $this->userWithPermissions([
            'crm_leads.view',
            'crm_leads.create',
            'crm_leads.import',
            'crm_contacts.create',
        ]);

        // Pin the most recent assignment to the importer so round-robin picks the agent.
        $seedLead = Lead::factory()->create(['owner_id' => $importer->id, 'assigned_to_id' => $importer->id]);
        LeadAssignmentHistory::query()->create([
            'lead_id' => $seedLead->id,
            'previous_owner_id' => null,
            'new_owner_id' => $importer->id,
            'previous_assigned_to_id' => null,
            'new_assigned_to_id' => $importer->id,
            'assigned_by_user_id' => $importer->id,
            'assignment_strategy' => 'round_robin',
            'reason' => 'Seed history',
            'assigned_at' => now(),
        ]);

        $this->assertCount(2, app(LeadAssignmentService::class)->getEligibleUsers());

        Notification::fake();

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'Auto', 'last_name' => 'Assign', 'email' => 'auto@example.com', 'phone' => '+251911000011']),
        ], $importer);

        $this->assertSame('committed', $batch->status);
        $this->assertSame(1, $batch->created_rows);

        $lead = Lead::query()->where('email', 'auto@example.com')->firstOrFail();
        $this->assertSame($agent->id, $lead->assigned_to_id);

        $history = LeadAssignmentHistory::query()->where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame($agent->id, $history->new_assigned_to_id);
        $this->assertSame('round_robin', $history->assignment_strategy);

        // The importer only receives the batch-completion alert, never one per row.
        Notification::assertNothingSentTo($agent);
        Notification::assertSentToTimes($importer, OperationalAlert::class, 1);
    }

    public function test_commit_persists_custom_field_values(): void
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

        $header = self::HEADER.',preferred_contact_time';
        $content = implode("\n", [
            $header,
            implode(',', [
                'John', 'Doe', 'john@example.com', '+251911000012', '', '', '', '', '', '', '', '', '',
                'Morning',
            ]),
        ]);

        $user = $this->crmUser();
        $file = UploadedFile::fake()->createWithContent('leads.csv', $content);

        $this->actingAs($user)
            ->post('/crm/leads/import/preview', ['file' => $file])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();
        $this->actingAs($user)->post("/crm/leads/import/{$batch->id}/commit")->assertRedirect();

        $lead = Lead::query()->where('email', 'john@example.com')->firstOrFail();

        $value = CustomFieldValue::query()
            ->where('entity_type', CrmEntityType::Lead)
            ->where('entity_id', $lead->id)
            ->firstOrFail();

        $this->assertSame('Morning', $value->value_text);
    }

    public function test_commit_does_not_fire_follow_up_automation(): void
    {
        $user = $this->crmUser();

        $rule = FollowUpRule::query()->create([
            'name' => 'Welcome call rule',
            'trigger_entity' => CrmEntityType::Lead,
            'trigger_event' => 'created',
            'activity_subject' => 'Welcome call',
            'due_days' => 2,
            'is_active' => true,
            'delay_minutes' => 0,
            'conditions' => [],
        ]);

        FollowUpRuleAction::query()->create([
            'follow_up_rule_id' => $rule->id,
            'action_type' => 'create_activity',
            'action_configuration' => ['subject' => 'Welcome call', 'due_days' => 1],
            'position' => 0,
        ]);

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'Bulk', 'last_name' => 'Import', 'email' => 'bulk@example.com', 'phone' => '+251911000013']),
        ], $user);

        $this->assertSame('committed', $batch->status);
        $this->assertSame(0, AutomationExecution::query()->where('follow_up_rule_id', $rule->id)->count());
        $this->assertSame(0, Activity::query()->count());

        // Control: a hand-entered lead still triggers the same active rule.
        app(LeadIntakeService::class)->create([
            'entry_mode' => 'new_person',
            'first_name' => 'Hand',
            'last_name' => 'Entered',
            'email' => 'hand@example.com',
            'phone' => '+251911000014',
        ], $user);

        $this->assertSame(1, AutomationExecution::query()->where('follow_up_rule_id', $rule->id)->count());
    }

    public function test_within_file_duplicates_are_skipped(): void
    {
        $user = $this->crmUser();

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'First', 'last_name' => 'Row', 'email' => 'same@example.com']),
            $this->row(['first_name' => 'Second', 'last_name' => 'Row', 'email' => 'SAME@example.com']),
        ], $user);

        $this->assertSame(1, $batch->created_rows);
        $this->assertSame(1, $batch->duplicate_rows);
        $this->assertSame(1, Lead::query()->count());

        $report = Storage::disk('local')->get($batch->skipped_report_path);
        $this->assertStringContainsString('Matches row 2 of this file', $report);
    }

    public function test_a_failed_batch_resumes_without_recreating_leads(): void
    {
        $user = $this->crmUser();
        $rows = [
            $this->row(['first_name' => 'One', 'last_name' => 'Row', 'email' => 'one@example.com', 'phone' => '+251911000021']),
            $this->row(['first_name' => 'Two', 'last_name' => 'Row', 'email' => 'two@example.com', 'phone' => '+251911000022']),
            $this->row(['first_name' => 'Three', 'last_name' => 'Row', 'email' => 'three@example.com', 'phone' => '+251911000023']),
        ];

        $this->actingAs($user)
            ->post('/crm/leads/import/preview', ['file' => $this->csv($rows)])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();
        $directory = 'imports/leads/'.$batch->batch_number;

        // Simulate a first attempt that created row 1, reported it, then crashed.
        Lead::factory()->create(['email' => 'one@example.com']);
        Storage::disk('local')->makeDirectory($directory);
        Storage::disk('local')->put($directory.'/errors.csv', "row,issues\n");
        Storage::disk('local')->put($directory.'/skipped.csv', "row,reason\n");

        LeadImportBatch::query()->whereKey($batch->id)->update([
            'status' => LeadImportBatch::STATUS_FAILED,
            'processed_rows' => 1,
            'created_rows' => 1,
            'error_rows' => 0,
            'duplicate_rows' => 0,
            'failure_reason' => 'Simulated crash',
        ]);

        $this->actingAs($user)
            ->post("/crm/leads/import/{$batch->id}/commit")
            ->assertRedirect();

        $batch->refresh();

        $this->assertSame('committed', $batch->status);
        $this->assertSame(3, $batch->created_rows);
        $this->assertSame(0, $batch->error_rows);

        // Row 1 is not created a second time; rows 2 and 3 are picked up from the resume point.
        $this->assertSame(3, Lead::query()->count());
        $this->assertSame(1, Lead::query()->where('email', 'one@example.com')->count());
        $this->assertSame(1, Lead::query()->where('email', 'two@example.com')->count());
        $this->assertSame(1, Lead::query()->where('email', 'three@example.com')->count());

        // The resumed attempt appends instead of rewriting the report headers.
        $errorReport = Storage::disk('local')->get($directory.'/errors.csv');
        $this->assertSame(1, substr_count($errorReport, 'row,issues'));
    }

    public function test_a_committed_batch_cannot_be_committed_twice(): void
    {
        $user = $this->crmUser();

        $batch = $this->previewAndCommit([
            $this->row(['first_name' => 'Once', 'last_name' => 'Only', 'email' => 'once@example.com', 'phone' => '+251911000015']),
        ], $user);

        $this->assertSame(1, Lead::query()->count());

        $this->actingAs($user)
            ->post("/crm/leads/import/{$batch->id}/commit")
            ->assertSessionHasErrors('batch');

        $this->assertSame(1, Lead::query()->count());
        $this->assertSame('committed', $batch->fresh()->status);
    }

    public function test_commit_and_report_routes_require_the_import_permission(): void
    {
        $user = $this->crmUser();
        $viewer = $this->userWithPermissions(['crm_leads.view']);

        $this->actingAs($user)
            ->post('/crm/leads/import/preview', ['file' => $this->csv([
                $this->row(['first_name' => 'Guard', 'last_name' => 'Test', 'email' => 'guard@example.com', 'phone' => '+251911000016']),
            ])])
            ->assertRedirect();

        $batch = LeadImportBatch::query()->latest('id')->firstOrFail();

        $this->actingAs($viewer)->post("/crm/leads/import/{$batch->id}/commit")->assertForbidden();
        $this->assertSame('previewed', $batch->fresh()->status);

        // No report exists yet, so an authorized download is a 404 rather than a leak.
        $this->actingAs($user)->get("/crm/leads/import/{$batch->id}/report/errors")->assertNotFound();
        $this->actingAs($viewer)->get("/crm/leads/import/{$batch->id}/report/errors")->assertForbidden();
    }
}
