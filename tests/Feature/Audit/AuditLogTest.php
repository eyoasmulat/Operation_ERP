<?php

namespace Tests\Feature\Audit;

use App\Authorization\DataScope;
use App\Models\AuditLog;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private function trail(): AuditTrail
    {
        return app(AuditTrail::class);
    }

    private function viewer(DataScope $scope = DataScope::All): User
    {
        return $this->userWithPermissions(['audit_logs.view', 'audit_logs.view_sensitive'], $scope);
    }

    private function latest(string $event): AuditLog
    {
        return AuditLog::query()->where('event', $event)->latest('id')->firstOrFail();
    }

    public function test_an_explicit_action_records_who_what_when_and_why(): void
    {
        $actor = User::factory()->create();
        $profile = EmployeeProfile::factory()->create();

        $this->trail()->record('leave.approved', $profile, ['status' => 'pending'], ['status' => 'approved'], 'Covered by the team', $actor);

        $log = $this->latest('leave.approved');

        $this->assertSame('leave', $log->log_name);
        $this->assertSame($actor->id, $log->causer_id);
        $this->assertSame($profile->getMorphClass(), $log->subject_type);
        $this->assertEquals($profile->id, $log->subject_id);
        $this->assertSame('Covered by the team', $log->reason);
        $this->assertNotNull($log->created_at);

        $changes = AuditLog::asArray($log->attribute_changes);
        $this->assertSame('pending', $changes['old']['status']);
        $this->assertSame('approved', $changes['attributes']['status']);
    }

    public function test_model_updates_are_logged_automatically_with_correct_before_and_after_values(): void
    {
        $admin = User::factory()->create();
        $profile = EmployeeProfile::factory()->create(['job_title' => 'Analyst']);

        $this->actingAs($admin);
        $profile->update(['job_title' => 'Senior Analyst', 'date_of_birth' => '1990-01-01']);

        $log = $this->latest('employee_profile.updated');
        $changes = AuditLog::asArray($log->attribute_changes);

        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame('Analyst', $changes['old']['job_title']);
        $this->assertSame('Senior Analyst', $changes['attributes']['job_title']);
        $this->assertStringNotContainsString('1990-01-01', json_encode($log->getAttributes()), 'Encrypted HR fields must not be copied into the audit trail.');
    }

    public function test_login_and_logout_are_recorded(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $login = $this->latest('auth.login');
        $this->assertSame($user->id, $login->causer_id);
        $this->assertNotNull($login->ip_address);

        $this->post(route('logout'));
        $this->assertSame($user->id, $this->latest('auth.logout')->causer_id);
    }

    public function test_secrets_are_redacted_at_every_depth_and_for_raw_activity_calls(): void
    {
        $profile = EmployeeProfile::factory()->create();

        $this->trail()->record('system_settings.updated', $profile, ['password' => 'old-secret'], [
            'smtp' => ['host' => 'mail.test', 'password' => 'hunter2'],
            'api_key' => 'sk-live-123',
            'items' => [['token' => 'tok-999', 'name' => 'kept']],
            'setting' => 'mail.password',
            'value' => 'plain-secret-value',
        ], null, null);

        activity('test')->withProperties(['nested' => ['client_secret' => 'raw-secret']])->log('raw');

        $stored = json_encode(AuditLog::query()->get()->map->getAttributes()->all());

        foreach (['old-secret', 'hunter2', 'sk-live-123', 'tok-999', 'plain-secret-value', 'raw-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }

        $this->assertStringContainsString('[REDACTED]', $stored);
        $this->assertStringContainsString('mail.test', $stored);
        $this->assertStringContainsString('kept', $stored);
    }

    public function test_system_actions_have_no_user_even_inside_a_signed_in_request(): void
    {
        $this->actingAs(User::factory()->create());
        $profile = EmployeeProfile::factory()->create();

        $this->trail()->record('attendance.record_created', $profile, null, ['closed' => true], null, null);

        $this->assertNull($this->latest('attendance.record_created')->causer_id);
    }

    public function test_the_same_action_is_not_recorded_twice(): void
    {
        $actor = User::factory()->create();
        $profile = EmployeeProfile::factory()->create();

        $this->trail()->record('project.status_changed', $profile, ['status' => 'a'], ['status' => 'b'], 'why', $actor);
        $this->trail()->record('project.status_changed', $profile, ['status' => 'a'], ['status' => 'b'], 'why', $actor);

        $this->assertSame(1, AuditLog::query()->where('event', 'project.status_changed')->count());

        // A plain "updated" report for a model that already audits itself would be a duplicate too.
        $before = AuditLog::query()->count();
        $this->trail()->record('employee_profile.updated', $profile, ['a' => 1], ['a' => 2], null, $actor);
        $this->assertSame($before, AuditLog::query()->count());
    }

    public function test_a_failed_audit_write_is_reported_and_fails_the_action_by_default(): void
    {
        $profile = EmployeeProfile::factory()->create();
        Log::spy();
        Schema::drop('activity_log');

        try {
            $this->trail()->record('project.updated', $profile, null, ['a' => 1], null, null);
            $this->fail('The audit failure must not be swallowed.');
        } catch (QueryException) {
            Log::shouldHaveReceived('critical')->once();
        }
    }

    public function test_entries_cannot_be_updated_or_deleted(): void
    {
        $user = User::factory()->create();
        activity('test')->causedBy($user)->log('entry');
        // User::factory() also writes user.created; pick the entry this test created.
        $log = AuditLog::query()->where('description', 'entry')->firstOrFail();

        foreach ([
            fn () => $log->update(['description' => 'tampered']),
            fn () => $log->delete(),
            fn () => AuditLog::query()->delete(),
            fn () => AuditLog::query()->update(['description' => 'tampered']),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('An audit entry was changed.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('entry', $log->fresh()->description);

        $viewer = $this->viewer();
        $this->actingAs($viewer)->put('/audit-logs')->assertStatus(405);
        $this->actingAs($viewer)->delete('/audit-logs')->assertStatus(405);
    }

    public function test_people_without_the_permission_cannot_open_the_page_or_a_record_history(): void
    {
        $profile = EmployeeProfile::factory()->create();
        $outsider = $this->userWithPermissions(['employees.view']);

        $this->get(route('audit.index'))->assertRedirect(route('login'));
        $this->actingAs($outsider)->get(route('audit.index'))->assertForbidden();
        $this->actingAs($outsider)->get(route('audit.index', ['module' => 'auth']))->assertForbidden();
        $this->actingAs($outsider)->get(route('audit.record', ['employee', $profile->id]))->assertForbidden();
    }

    public function test_the_list_is_paginated_newest_first_and_filterable(): void
    {
        $alice = User::factory()->create(['name' => 'Alice']);
        $bob = User::factory()->create(['name' => 'Bob']);

        activity('project')->event('project.created')->causedBy($alice)->createdAt(now()->subDays(10))->log('old entry');

        foreach (range(1, 29) as $n) {
            activity('task')->event('task.status_changed')->causedBy($bob)->log("task {$n}");
        }

        $newest = activity('project')->event('project.created')->causedBy($alice)->log('newest entry');

        $viewer = $this->viewer();
        $data = fn (array $query = []) => $this->actingAs($viewer)->getJson(route('audit.data', ['draw' => 1, 'start' => 0, 'length' => 25, ...$query]));

        // Only the entries this test wrote: factories also write user.created history.
        $data(['module' => 'project'])->assertOk()->assertJsonPath('recordsFiltered', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.actions', fn (string $html) => str_contains($html, 'data-id="'.$newest->id.'"'));

        $data(['module' => 'task'])->assertJsonPath('recordsFiltered', 29)->assertJsonCount(25, 'data');
        $data(['module' => 'task', 'start' => 25])->assertJsonCount(4, 'data');
        $data(['user_id' => $alice->id, 'module' => 'project'])->assertJsonPath('recordsFiltered', 2);
        $data(['action' => 'project.created'])->assertJsonPath('recordsFiltered', 2);
        $data(['module' => 'project', 'from' => now()->subDays(2)->toDateString(), 'to' => now()->toDateString()])->assertJsonPath('recordsFiltered', 1);
        $data(['module' => 'task', 'q' => 'task 7'])->assertJsonPath('recordsFiltered', 1);
        $data(['module' => 'task', 'search' => ['value' => 'task 7']])->assertJsonPath('recordsFiltered', 1);

        $data(['from' => '2026-12-31', 'to' => '2026-01-01'])->assertStatus(422)->assertJsonValidationErrors('to');

        $this->actingAs($viewer)->get(route('audit.index', ['from' => '2026-12-31', 'to' => '2026-01-01']))
            ->assertSessionHasErrors('to');

        $this->actingAs($viewer)->get(route('audit.index', ['module' => 'task']))
            ->assertInertia(fn (Assert $page) => $page->component('audit/index')->where('filters.module', 'task')->has('options.modules'));
    }

    public function test_a_record_history_shows_only_that_record_and_respects_data_access(): void
    {
        $mine = EmployeeProfile::factory()->create();
        $other = EmployeeProfile::factory()->create();
        $mine->update(['job_title' => 'Changed']);

        $admin = $this->viewer();

        $this->actingAs($admin)->get(route('audit.record', ['employee', $mine->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('audit/record')
                ->where('logs.total', AuditLog::query()->where('subject_id', $mine->id)->where('subject_type', $mine->getMorphClass())->count())
            );

        $this->actingAs($admin)->get(route('audit.record', ['not_a_type', 1]))->assertNotFound();

        // A role scoped to "own records" may see the audit page, but not another person's history.
        $scoped = $this->viewer(DataScope::Own);
        $this->actingAs($scoped)->get(route('audit.record', ['employee', $other->id]))->assertForbidden();
    }

    public function test_a_scoped_viewer_only_sees_entries_they_are_allowed_to_see(): void
    {
        $scoped = $this->viewer(DataScope::Own);
        $someoneElse = User::factory()->create();
        $profile = EmployeeProfile::factory()->create();

        activity('employee')->event('employee.updated')->causedBy($someoneElse)->performedOn($profile)->log('hidden');
        activity('employee')->event('employee.updated')->causedBy($scoped)->performedOn($profile)->log('mine');

        $this->actingAs($scoped)->getJson(route('audit.data', ['module' => 'employee', 'draw' => 1, 'start' => 0, 'length' => 25]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);
    }
}
