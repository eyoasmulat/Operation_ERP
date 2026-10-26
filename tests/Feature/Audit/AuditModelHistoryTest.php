<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\Concerns\Audited;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AuditModelHistoryTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_every_encrypted_attribute_of_an_audited_model_is_excluded_from_the_audit_trail(): void
    {
        foreach ((new Finder)->files()->in(app_path('Models'))->name('*.php')->depth(0) as $file) {
            $class = 'App\\Models\\'.$file->getBasename('.php');

            if (! class_exists($class) || ! in_array(Audited::class, class_uses_recursive($class), true)) {
                continue;
            }

            $model = new $class;
            $method = new ReflectionMethod($model, 'auditExcept');
            $excluded = $method->invoke($model);

            foreach ($model->getCasts() as $attribute => $cast) {
                if (is_string($cast) && (str_starts_with($cast, 'encrypted') || str_contains($cast, 'Encrypted'))) {
                    $this->assertContains($attribute, $excluded, "{$class}::{$attribute} is encrypted but not in auditExcept().");
                }
            }
        }

        $this->assertContains('date_of_birth', (new ReflectionMethod(EmployeeProfile::class, 'auditExcept'))->invoke(new EmployeeProfile));
        $this->assertContains('reason', (new ReflectionMethod(EmployeeLifecycleCase::class, 'auditExcept'))->invoke(new EmployeeLifecycleCase));
    }

    public function test_personal_values_never_reach_the_audit_table(): void
    {
        $profile = EmployeeProfile::factory()->create(['phone' => '+251911000111']);
        $profile->update(['date_of_birth' => '1991-02-03', 'home_address' => '12 Secret Street', 'phone' => '+251911000222', 'job_title' => 'Lead']);

        $stored = json_encode(AuditLog::query()->get()->map->getAttributes()->all());

        foreach (['1991-02-03', '12 Secret Street', '+251911000111', '+251911000222'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }

        $this->assertStringContainsString('Lead', $stored);
    }

    public function test_automatic_history_uses_catalog_names_and_a_plain_explicit_duplicate_is_skipped(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $profile = EmployeeProfile::factory()->create();
        $profile->update(['job_title' => 'New title']);

        $before = AuditLog::query()->where('event', 'employee_profile.updated')->count();
        $this->assertSame(1, $before);

        app(AuditTrail::class)->record('employee_profile.updated', $profile, ['a' => 1], ['a' => 2], null, $actor);
        $this->assertSame($before, AuditLog::query()->where('event', 'employee_profile.updated')->count());
    }

    public function test_an_explicit_call_that_carries_a_reason_is_kept(): void
    {
        $actor = User::factory()->create();
        $profile = EmployeeProfile::factory()->create();

        app(AuditTrail::class)->record('employee_profile.updated', $profile, ['status' => 'a'], ['status' => 'b'], 'Business reason', $actor);

        $this->assertSame('Business reason', AuditLog::query()->where('event', 'employee_profile.updated')->latest('id')->firstOrFail()->reason);
    }

    public function test_role_changes_are_recorded_automatically_as_security_history(): void
    {
        $role = $this->makeRole('Auditor '.uniqid());
        $role->update(['is_active' => false]);

        $log = AuditLog::query()->where('event', 'role.updated')->latest('id')->firstOrFail();

        $this->assertSame('security', $log->retention_class);
        $this->assertTrue($log->is_sensitive);
    }
}
