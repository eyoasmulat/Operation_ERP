<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserPermissionGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditExplorerSelfServiceTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_my_activity_shows_only_the_signed_in_persons_own_entries_without_any_audit_permission(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        activity('auth')->event('auth.login')->causedBy($me)->tap(fn ($a) => $a->ip_address = '192.0.2.1')->log('in');
        activity('auth')->event('auth.login')->causedBy($other)->tap(fn ($a) => $a->ip_address = '192.0.2.99')->log('in');
        activity('task')->event('task.status_changed')->causedBy($me)->log('mine');
        activity('task')->event('task.status_changed')->causedBy($other)->log('theirs');

        $this->actingAs($me)->get(route('my.activity'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('audit/my-activity')
            ->has('filters')
            ->has('summary'));

        $logins = $this->getJson(route('my.activity', [
            'table' => 'logins',
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]))->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->assertStringContainsString('192.0.2.1', $logins->json('data.0.ip_address'));
        $this->assertStringNotContainsString('192.0.2.99', $logins->getContent());

        $actions = $this->getJson(route('my.activity', [
            'table' => 'actions',
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]))->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->assertStringContainsString('Status changed', $actions->json('data.0.event'));
        $this->assertStringNotContainsString('theirs', $actions->getContent());
    }

    public function test_my_activity_requires_sign_in(): void
    {
        $this->get(route('my.activity'))->assertRedirect(route('login'));
    }

    public function test_access_review_needs_view_sensitive_and_lists_grants_expiring_soon(): void
    {
        $plain = $this->userWithPermissions(['audit_logs.view']);
        $reviewer = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive']);

        $this->actingAs($plain)->get(route('audit.access-review'))->assertForbidden();
        $this->actingAs($plain)->getJson(route('audit.access-review.data'))->assertForbidden();

        $this->syncPermissions();
        $grant = UserPermissionGrant::query()->create([
            'user_id' => $plain->id,
            'permission_id' => Permission::query()->where('name', 'audit_logs.view')->value('id'),
            'effect' => 'allow',
            'expires_at' => now()->addDays(10),
        ]);

        $this->actingAs($reviewer)->get(route('audit.access-review'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('audit/access-review')->has('expiring', 1)->where('expiring.0.id', $grant->id));

        $this->actingAs($reviewer)->getJson(route('audit.access-review.data', ['draw' => 1, 'start' => 0, 'length' => 50]))->assertOk()->assertJsonStructure(['data']);
    }

    public function test_expired_grants_are_recorded_once(): void
    {
        $user = User::factory()->create();
        $this->syncPermissions();
        UserPermissionGrant::query()->create([
            'user_id' => $user->id,
            'permission_id' => Permission::query()->where('name', 'audit_logs.view')->value('id'),
            'effect' => 'allow',
            'expires_at' => now()->subHour(),
        ]);

        $this->artisan('audit:record-expired-grants')->assertExitCode(0);
        $this->artisan('audit:record-expired-grants')->assertExitCode(0);

        $this->assertSame(1, AuditLog::query()->where('event', 'grant.expired')->count());
    }

    public function test_the_dashboard_summary_needs_view_sensitive_and_shows_seal_status_only_with_verify(): void
    {
        $sensitive = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive']);
        $verifier = $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive', 'audit_logs.verify']);
        $plain = $this->userWithPermissions(['audit_logs.view']);

        $this->actingAs($plain)->getJson(route('audit.summary'))->assertForbidden();
        $this->actingAs($sensitive)->getJson(route('audit.summary'))->assertOk()->assertJsonPath('seal', null);
        $this->actingAs($verifier)->getJson(route('audit.summary'))->assertOk()->assertJsonPath('seal.last_check', 'never');
    }

    public function test_the_explorer_and_timeline_queries_use_the_new_indexes(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL: EXPLAIN plans and ANALYZE are Postgres-only.');
        }

        $rows = [];

        foreach (range(1, 20000) as $n) {
            $rows[] = ['log_name' => 'task', 'event' => 'task.updated', 'description' => 'x', 'module' => $n % 50 === 0 ? 'task' : 'project',
                'subject_type' => 'task', 'subject_id' => $n % 500, 'request_id' => $n % 7000 === 0 ? '00000000-0000-4000-8000-000000000001' : null,
                'created_at' => now()->subMinutes($n), 'updated_at' => now()];
        }

        foreach (array_chunk($rows, 2000) as $chunk) {
            DB::table('activity_log')->insert($chunk);
        }

        DB::statement('ANALYZE activity_log');

        $plans = [
            "select * from activity_log where module = 'task' order by created_at desc limit 25" => 'audit_module_event_created_index',
            "select * from activity_log where subject_type = 'task' and subject_id = 7 order by created_at desc limit 25" => 'audit_subject_created_index',
            "select * from activity_log where request_id = '00000000-0000-4000-8000-000000000001'" => 'audit_request_id_index',
        ];

        DB::transaction(function () use ($plans): void {
            DB::statement('SET LOCAL enable_seqscan = off');

            foreach ($plans as $sql => $index) {
                $plan = collect(DB::select('EXPLAIN '.$sql))->map(fn ($row) => array_values((array) $row)[0])->implode("\n");
                $this->assertStringContainsString($index, $plan, $sql);
            }
        });
    }
}
