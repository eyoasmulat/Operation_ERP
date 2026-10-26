<?php

namespace Tests\Feature\Authorization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AccessExposureTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_only_permission_names_are_shared_with_the_frontend(): void
    {
        $user = $this->userWithPermissions(['accounts.view', 'employees.view']);
        $user->forceFill(['remember_token' => 'secret-remember-token'])->save();

        $page = $this->actingAs($user)->get(route('dashboard'))->assertOk()->inertiaPage();

        $this->assertEqualsCanonicalizing(['accounts.view', 'employees.view'], $page['props']['auth']['permissions']);
        $this->assertSame(['id', 'name', 'email'], array_keys($page['props']['auth']['user']));

        $json = json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($user->password, $json);
        $this->assertStringNotContainsString('secret-remember-token', $json);
        $this->assertStringNotContainsString('user_permission_grants', $json);
    }

    public function test_a_user_without_access_sees_no_permissions(): void
    {
        $this->syncPermissions();

        $page = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->inertiaPage();

        $this->assertSame([], $page['props']['auth']['permissions']);
        $this->assertNotContains('audit_logs.view', $page['props']['auth']['permissions']);
        $this->assertNotContains('crm_settings.manage', $page['props']['auth']['permissions']);
        $this->assertNotContains('crm_leads.view', $page['props']['auth']['permissions']);
    }
}
