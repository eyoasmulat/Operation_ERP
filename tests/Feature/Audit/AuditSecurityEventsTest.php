<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Audit\AuditEventSubscriber;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditSecurityEventsTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_a_failed_login_stores_a_hash_of_the_email_and_never_the_password(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'definitely-wrong-password']);

        $log = AuditLog::query()->where('event', 'auth.login_failed')->firstOrFail();
        $stored = json_encode($log->getAttributes());

        $this->assertSame('warning', $log->severity);
        $this->assertSame('failed', $log->outcome);
        $this->assertNotNull($log->ip_address);
        $this->assertStringNotContainsString('definitely-wrong-password', $stored);
        $this->assertStringNotContainsString($user->email, $stored);
        $this->assertSame(AuditEventSubscriber::hashEmail($user->email), $log->attribute_changes['attributes']['email_hash']);
    }

    public function test_repeated_failures_record_a_lockout(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 8) as $ignored) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->assertTrue(AuditLog::query()->where('event', 'auth.lockout')->exists());
    }

    public function test_password_reset_request_change_and_email_verification_are_recorded(): void
    {
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);
        $this->assertTrue(AuditLog::query()->where('event', 'auth.password_reset_requested')->exists());
        $this->assertStringNotContainsString($user->email, json_encode(AuditLog::query()->where('event', 'auth.password_reset_requested')->first()->getAttributes()));

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'A-new-Passw0rd!x',
            'password_confirmation' => 'A-new-Passw0rd!x',
        ]);
        $this->assertTrue(AuditLog::query()->where('event', 'auth.password_changed')->where('causer_id', $user->id)->exists());

        Event::dispatch(new Verified($user));
        $this->assertTrue(AuditLog::query()->where('event', 'auth.email_verified')->exists());
    }

    public function test_downloads_are_always_logged_with_the_filename_and_outcome(): void
    {
        $user = User::factory()->create();
        $profile = EmployeeProfile::factory()->create();

        app(AuditAccessLogger::class)->downloaded('employee.document_downloaded', $profile, $user, ['filename' => 'contract.pdf']);
        app(AuditAccessLogger::class)->downloaded('employee.document_downloaded', $profile, $user, ['filename' => 'contract.pdf'], 'denied');

        $logs = AuditLog::query()->where('event', 'employee.document_downloaded')->orderBy('id')->get();

        $this->assertCount(2, $logs);
        $this->assertSame('success', $logs[0]->outcome);
        $this->assertSame('denied', $logs[1]->outcome);
        $this->assertTrue($logs[0]->is_sensitive);
        $this->assertSame('contract.pdf', $logs[0]->attribute_changes['attributes']['filename']);
    }

    public function test_exports_record_report_filters_and_row_count(): void
    {
        $user = User::factory()->create();

        app(AuditAccessLogger::class)->exported('crm.pipeline', ['status' => 'open'], 42, $user);

        $log = AuditLog::query()->where('event', 'report.exported')->firstOrFail();
        $this->assertSame(42, $log->attribute_changes['attributes']['rows']);
    }

    public function test_viewed_events_are_deduplicated_for_ten_minutes(): void
    {
        $user = User::factory()->create();
        $profile = EmployeeProfile::factory()->create();

        foreach (range(1, 3) as $ignored) {
            app(AuditAccessLogger::class)->viewed('employee_profile.sensitive_viewed', $profile, $user);
        }

        $this->assertSame(1, AuditLog::query()->where('event', 'employee_profile.sensitive_viewed')->count());
    }

    public function test_a_403_is_recorded_once_per_minute_and_the_response_is_unchanged(): void
    {
        Cache::flush();
        $user = $this->userWithPermissions(['employees.view']);

        $first = $this->actingAs($user)->get(route('audit.index'));
        $second = $this->actingAs($user)->get(route('audit.index'));

        $first->assertForbidden();
        $second->assertForbidden();

        $logs = AuditLog::query()->where('event', 'security.access_denied')->get();
        $this->assertCount(1, $logs);
        $this->assertSame('denied', $logs[0]->outcome);
        $this->assertSame('audit.index', $logs[0]->attribute_changes['attributes']['route']);
    }

    public function test_a_failing_audit_write_never_changes_the_403(): void
    {
        $user = $this->userWithPermissions(['employees.view']);
        Schema::drop('activity_log');

        $this->actingAs($user)->get(route('audit.index'))->assertForbidden();
    }

    public function test_a_failed_job_is_recorded_as_a_platform_event(): void
    {
        $job = \Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\Example');
        $job->shouldReceive('getQueue')->andReturn('default');

        Event::dispatch(new JobFailed('database', $job, new \RuntimeException('boom')));

        $log = AuditLog::query()->where('event', 'platform.job_failed')->firstOrFail();
        $this->assertSame('warning', $log->severity);
        $this->assertSame('App\\Jobs\\Example', $log->attribute_changes['attributes']['job']);
    }
}
