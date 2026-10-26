<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\ActivityLogAuditTrail;
use App\Services\Audit\AuditAlertEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditAlertsTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private User $recipient;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->recipient = $this->userWithPermissions(['audit_alerts.manage']);
    }

    private function evaluate(): int
    {
        return app(AuditAlertEvaluator::class)->evaluate();
    }

    private function alerts(): int
    {
        return AuditLog::query()->where('event', 'audit.alert_raised')->count();
    }

    public function test_five_failed_logins_from_one_address_raise_one_alert_and_not_a_duplicate(): void
    {
        foreach (range(1, 5) as $n) {
            activity('auth')->event('auth.login_failed')->tap(function ($a) use ($n): void {
                $a->ip_address = '203.0.113.9';
                $a->attribute_changes = collect(['attributes' => ['email_hash' => 'hash-'.$n]]);
            })->log('failed');
        }

        $this->assertSame(1, $this->evaluate());
        $this->assertSame(0, $this->evaluate(), 'The same alert must not repeat inside its window.');
        $this->assertSame(1, $this->alerts());
        $this->assertSame(1, $this->recipient->notifications()->count());
    }

    public function test_four_failed_logins_do_not_alert(): void
    {
        foreach (range(1, 4) as $n) {
            activity('auth')->event('auth.login_failed')->tap(fn ($a) => $a->ip_address = '203.0.113.10')->log('failed');
        }

        $this->assertSame(0, $this->evaluate());
    }

    public function test_repeated_failures_for_one_account_alert_even_from_different_addresses(): void
    {
        foreach (range(1, 5) as $n) {
            activity('auth')->event('auth.login_failed')->tap(function ($a) use ($n): void {
                $a->ip_address = '198.51.100.'.$n;
                $a->attribute_changes = collect(['attributes' => ['email_hash' => 'same-account']]);
            })->log('failed');
        }

        $this->assertSame(1, $this->evaluate());
    }

    public function test_a_change_to_an_administrator_level_role_alerts_critically(): void
    {
        $admin = $this->administrator();
        $role = $admin->roles()->firstOrFail();

        activity('role')->event('role.permissions_changed')->performedOn($role)->causedBy($admin)->log('changed');

        $this->assertSame(1, $this->evaluate());
        $this->assertSame('critical', AuditLog::query()->where('event', 'audit.alert_raised')->firstOrFail()->severity);
    }

    public function test_a_change_to_an_ordinary_role_does_not_alert(): void
    {
        $role = $this->makeRole('Ordinary '.uniqid(), ['projects.view']);
        activity('role')->event('role.permissions_changed')->performedOn($role)->log('changed');

        $this->assertSame(0, $this->evaluate());
    }

    public function test_ten_deletes_by_one_person_in_five_minutes_alert(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 10) as $ignored) {
            activity('task')->event('task.deleted')->causedBy($user)->log('deleted');
        }

        $this->assertSame(1, $this->evaluate());
    }

    public function test_three_exports_by_one_person_in_an_hour_alert(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 3) as $ignored) {
            activity('audit')->event('audit.exported')->causedBy($user)->log('exported');
        }

        $this->assertSame(1, $this->evaluate());
    }

    public function test_a_failed_verification_alerts_critically(): void
    {
        activity('audit')->event('audit.verification_failed')->log('failed');

        $this->assertSame(1, $this->evaluate());
    }

    public function test_an_audit_write_failure_alerts(): void
    {
        Cache::put(ActivityLogAuditTrail::WRITE_FAILURE_CACHE_KEY, now()->timestamp, 3600);

        $this->assertSame(1, $this->evaluate());
    }

    public function test_only_holders_of_the_alert_permission_are_notified(): void
    {
        $bystander = $this->userWithPermissions(['audit_logs.view']);
        activity('audit')->event('audit.verification_failed')->log('failed');

        $this->evaluate();

        $this->assertSame(0, $bystander->notifications()->count());
        $this->assertSame(1, $this->recipient->notifications()->count());
    }

    public function test_thresholds_come_from_configuration(): void
    {
        config(['audit.alerts.failed_logins.threshold' => 2]);

        foreach (range(1, 2) as $ignored) {
            activity('auth')->event('auth.login_failed')->tap(fn ($a) => $a->ip_address = '203.0.113.50')->log('failed');
        }

        $this->assertSame(1, $this->evaluate());
    }
}
