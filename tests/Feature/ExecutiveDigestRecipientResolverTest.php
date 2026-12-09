<?php

namespace Tests\Feature;

use App\Models\ExecutiveDigestSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\ExecutiveDigest\ExecutiveDigestRecipientResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ExecutiveDigestRecipientResolverTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_recipient_resolution_excludes_deactivated_or_unpermitted_users(): void
    {
        $eligible = $this->userWithPermissions(['executive_digest.receive']);
        $ineligible = User::factory()->create();
        $deactivated = $this->userWithPermissions(['executive_digest.receive']);
        $deactivated->forceFill(['deactivated_at' => now()])->save();
        $setting = ExecutiveDigestSetting::query()->create([
            'id' => 1,
            'enabled' => true,
            'send_at' => '08:00:00',
            'sections' => ['finance'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
            'recipient_role_ids' => [],
            'recipient_user_ids' => [$eligible->id, $ineligible->id, $deactivated->id],
        ]);

        $recipients = app(ExecutiveDigestRecipientResolver::class)->resolve($setting);

        $this->assertSame([$eligible->id], $recipients->modelKeys());
    }

    public function test_inactive_or_unpermitted_role_only_config_returns_empty_instead_of_all_users(): void
    {
        $unselectedPermitted = $this->userWithPermissions(['executive_digest.receive']);
        $inactiveRole = Role::query()->create([
            'name' => 'Inactive Executive Role',
            'guard_name' => 'web',
            'is_active' => false,
        ]);

        $setting = ExecutiveDigestSetting::query()->create([
            'id' => 1,
            'enabled' => true,
            'send_at' => '08:00:00',
            'sections' => ['finance'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
            'recipient_role_ids' => [$inactiveRole->id],
            'recipient_user_ids' => [],
        ]);

        $recipients = app(ExecutiveDigestRecipientResolver::class)->resolve($setting);

        $this->assertNotNull($unselectedPermitted->id);
        $this->assertTrue($recipients->isEmpty());
    }
}
