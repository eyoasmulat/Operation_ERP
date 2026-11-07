<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\Lead;
use App\Models\User;
use App\Services\Search\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The ⌘K palette reads GET /search. What matters most here is that every source is
 * narrowed by the same rule as its own list page, so a record the person could not
 * open never appears in the palette.
 */
class GlobalSearchTest extends TestCase
{
    use CreatesCrmUsers;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/search?q=zephyr')->assertRedirect(route('login'));
    }

    public function test_a_one_character_term_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/search?q=a')
            ->assertStatus(422)
            ->assertJsonValidationErrors('q');
    }

    public function test_returns_grouped_results_that_link_to_the_record(): void
    {
        $searcher = $this->userWithPermissions(['employees.view']);
        $employee = EmployeeProfile::factory()->create(['full_name' => 'Zephyr Quill']);

        $payload = $this->actingAs($searcher)->getJson('/search?q=zephyr')->assertOk()->json();

        $this->assertSame('zephyr', $payload['query']);

        $items = $this->items($payload, 'people');
        $this->assertCount(1, $items);
        $this->assertSame('Zephyr Quill', $items[0]['title']);
        $this->assertSame($employee->id, $items[0]['id']);
        $this->assertSame(route('employees.show', $employee), $items[0]['url']);
        $this->assertSame('people', $items[0]['group']);
    }

    public function test_people_are_not_returned_without_the_employees_permission(): void
    {
        EmployeeProfile::factory()->create(['full_name' => 'Zephyr Quill']);

        $payload = $this->actingAs(User::factory()->create())->getJson('/search?q=zephyr')->assertOk()->json();

        $this->assertSame([], $this->items($payload, 'people'));
    }

    public function test_leads_are_returned_only_for_users_with_crm_access(): void
    {
        Lead::factory()->create(['first_name' => 'Quixotic', 'last_name' => 'Leadley']);

        $withoutCrm = $this->actingAs(User::factory()->create())
            ->getJson('/search?q=quixotic')
            ->assertOk()
            ->json();
        $this->assertSame([], $this->items($withoutCrm, 'leads'));

        $withCrm = $this->actingAs($this->crmUser())
            ->getJson('/search?q=quixotic')
            ->assertOk()
            ->json();
        $this->assertCount(1, $this->items($withCrm, 'leads'));
    }

    public function test_soft_deleted_records_are_not_returned(): void
    {
        $searcher = $this->userWithPermissions(['employees.view']);
        EmployeeProfile::factory()->create(['full_name' => 'Zephyr Quill'])->delete();

        $payload = $this->actingAs($searcher)->getJson('/search?q=zephyr')->assertOk()->json();

        $this->assertSame([], $this->items($payload, 'people'));
    }

    public function test_each_source_is_capped_so_one_module_cannot_flood_the_palette(): void
    {
        $searcher = $this->userWithPermissions(['employees.view']);
        EmployeeProfile::factory()->count(GlobalSearch::PER_SOURCE + 2)->create(['full_name' => 'Capricia Bulk']);

        $items = $this->items(
            $this->actingAs($searcher)->getJson('/search?q=capricia')->assertOk()->json(),
            'people',
        );

        $this->assertCount(GlobalSearch::PER_SOURCE, $items);
    }

    public function test_sql_wildcards_in_the_term_are_matched_literally(): void
    {
        $searcher = $this->userWithPermissions(['employees.view']);
        EmployeeProfile::factory()->create(['full_name' => 'Zephyr Quill']);

        $payload = $this->actingAs($searcher)->getJson('/search?q=%25%25')->assertOk()->json();

        $this->assertSame([], $this->items($payload, 'people'));
    }

    public function test_sources_with_no_hits_are_left_out_entirely(): void
    {
        $searcher = $this->userWithPermissions(['employees.view']);
        EmployeeProfile::factory()->create(['full_name' => 'Zephyr Quill']);

        $payload = $this->actingAs($searcher)->getJson('/search?q=zephyr')->assertOk()->json();

        $this->assertSame(['people'], array_column($payload['groups'], 'key'));
    }

    /**
     * Items of one group, or an empty list when that group had no hits.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function items(array $payload, string $key): array
    {
        foreach ($payload['groups'] ?? [] as $group) {
            if (($group['key'] ?? null) === $key) {
                return $group['items'];
            }
        }

        return [];
    }
}
