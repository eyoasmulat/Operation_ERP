<?php

namespace Tests\Feature;

use App\Jobs\ExecutiveDigest\SendExecutiveDigestTestMailJob;
use App\Models\ExecutiveDigestSetting;
use App\Models\User;
use App\Services\ExecutiveDigest\ExecutiveDigestSettingsService;
use App\Services\ExecutiveDigest\ExecutiveDigestSnapshotBuilder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ExecutiveDigestSettingsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_settings_page_is_limited_to_system_settings_viewers(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings/system/executive-digest')
            ->assertForbidden();

        $viewer = $this->userWithPermissions(['system_settings.view']);

        $this->actingAs($viewer)
            ->get('/settings/system/executive-digest')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/executive-digest')
                ->where('settings.send_at', '08:00')
                ->where('settings.enabled', false)
                ->where('can_update', false)
                ->has('sections.finance')
                ->where('currency', 'ETB'));
    }

    public function test_admin_saves_daily_digest_settings_and_recipient_configuration(): void
    {
        $admin = $this->userWithPermissions(['system_settings.update']);
        $recipient = $this->userWithPermissions(['executive_digest.receive']);

        $response = $this->actingAs($admin)->put('/settings/system/executive-digest', [
            'enabled' => true,
            'send_at' => '08:15',
            'sections' => ['finance', 'operations'],
            'cost_center_budget_percent' => 85,
            'escalation_pending_hours' => 36,
            'recipient_role_ids' => [],
            'recipient_user_ids' => [$recipient->id],
            'reason' => 'Executive requested daily delivery.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $setting = ExecutiveDigestSetting::query()->firstOrFail();
        $this->assertTrue($setting->enabled);
        $this->assertSame('08:15:00', $setting->send_at);
        $this->assertSame(['finance', 'operations'], $setting->sections);
        $this->assertSame(85, $setting->thresholds['cost_center_budget_percent']);
        $this->assertSame([$recipient->id], $setting->recipient_user_ids);
        $this->assertSame($admin->id, $setting->updated_by);
    }

    public function test_user_without_digest_permission_cannot_be_added_as_a_recipient(): void
    {
        $admin = $this->userWithPermissions(['system_settings.update']);
        $unprivilegedUser = User::factory()->create();

        $this->actingAs($admin)
            ->put('/settings/system/executive-digest', [
                'enabled' => true,
                'send_at' => '08:00',
                'sections' => ['finance'],
                'cost_center_budget_percent' => 80,
                'escalation_pending_hours' => 24,
                'recipient_role_ids' => [],
                'recipient_user_ids' => [$unprivilegedUser->id],
            ])
            ->assertSessionHasErrors('recipient_user_ids');

        $this->assertDatabaseCount('executive_digest_settings', 0);
    }

    public function test_test_digest_is_queued_only_to_the_requesting_administrator(): void
    {
        Queue::fake([SendExecutiveDigestTestMailJob::class]);
        $admin = $this->userWithPermissions(['system_settings.update']);

        $this->actingAs($admin)
            ->post('/settings/system/executive-digest/test')
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Queue::assertPushed(SendExecutiveDigestTestMailJob::class, fn (SendExecutiveDigestTestMailJob $job): bool => $job->userId === $admin->id
            && $job->email === $admin->email
            && $job->reportDate === now(config('hr.timezone'))->toDateString()
            && $job->sections === config('executive_digest.defaults.sections'));
    }

    public function test_test_digest_job_refuses_delivery_if_requester_loses_permission(): void
    {
        Mail::fake();
        $admin = $this->userWithPermissions(['system_settings.update']);
        $job = new SendExecutiveDigestTestMailJob(
            userId: $admin->id,
            email: $admin->email,
            reportDate: now(config('hr.timezone'))->toDateString(),
            sections: ['finance'],
            thresholds: ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
        );
        $admin->syncRoles([]);
        $this->flushAccess();

        try {
            $job->handle(
                app(ExecutiveDigestSettingsService::class),
                app(ExecutiveDigestSnapshotBuilder::class),
            );
            $this->fail('Expected revoked digest authorization to block the test email.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        Mail::assertNothingSent();
    }
}
