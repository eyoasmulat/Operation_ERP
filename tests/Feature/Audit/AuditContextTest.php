<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditTrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_web_request_writes_request_id_route_method_user_agent_and_hashed_session(): void
    {
        $user = User::factory()->create();
        $requestId = (string) Str::uuid();

        $this->withHeaders(['X-Request-Id' => $requestId, 'User-Agent' => 'AuditTest/1.0'])
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertHeader('X-Request-Id', $requestId);

        $log = AuditLog::query()->where('event', 'auth.login')->latest('id')->firstOrFail();

        $this->assertSame($requestId, $log->request_id);
        $this->assertSame('login.store', $log->route_name);
        $this->assertSame('POST', $log->http_method);
        $this->assertSame('AuditTest/1.0', $log->user_agent);
        $this->assertSame('web', $log->source);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $log->session_id_hash);
    }

    public function test_an_invalid_request_id_header_is_replaced_by_a_new_uuid(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['X-Request-Id' => 'not-a-uuid'])->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertTrue(Str::isUuid((string) AuditLog::query()->where('event', 'auth.login')->latest('id')->value('request_id')));
    }

    public function test_batch_groups_two_events_under_one_uuid(): void
    {
        $profile = EmployeeProfile::factory()->create();
        $actor = User::factory()->create();

        app(AuditContext::class)->batch(function () use ($profile, $actor): void {
            app(AuditTrail::class)->record('leave.approved', $profile, null, ['a' => 1], 'x', $actor);
            app(AuditTrail::class)->record('leave.rejected', $profile, null, ['a' => 2], 'y', $actor);
        });
        app(AuditTrail::class)->record('leave.returned', $profile, null, ['a' => 3], 'z', $actor);

        $a = AuditLog::query()->where('event', 'leave.approved')->firstOrFail();
        $b = AuditLog::query()->where('event', 'leave.rejected')->firstOrFail();
        $c = AuditLog::query()->where('event', 'leave.returned')->firstOrFail();

        $this->assertNotNull($a->batch_uuid);
        $this->assertSame($a->batch_uuid, $b->batch_uuid);
        $this->assertNull($c->batch_uuid);
    }

    public function test_console_writes_source_console_and_explicit_values_are_never_overwritten(): void
    {
        $profile = EmployeeProfile::factory()->create();
        app(AuditTrail::class)->record('leave.approved', $profile, null, ['a' => 1], 'x', null);

        $this->assertSame('console', AuditLog::query()->where('event', 'leave.approved')->firstOrFail()->source);

        activity('leave')->event('leave.rejected')->tap(fn ($a) => $a->source = 'queue')->log('explicit');
        $this->assertSame('queue', AuditLog::query()->where('event', 'leave.rejected')->firstOrFail()->source);
    }

    public function test_entries_are_classified_from_the_catalog(): void
    {
        $profile = EmployeeProfile::factory()->create();
        $profile->update(['job_title' => 'Changed']);

        $log = AuditLog::query()->where('event', 'employee_profile.updated')->firstOrFail();

        $this->assertTrue($log->is_sensitive);
        $this->assertSame('hr', $log->retention_class);
        $this->assertSame('employee_profile', $log->module);
    }

    public function test_an_unknown_event_name_is_rejected_outside_production(): void
    {
        $profile = EmployeeProfile::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        app(AuditTrail::class)->record('made.up_event', $profile, null, ['a' => 1], null, null);
    }
}
