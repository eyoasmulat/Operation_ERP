<?php

namespace Tests\Feature\Settings;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use App\Services\Settings\SettingsRegistry;
use App\Services\Settings\SettingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function manager(): User
    {
        return $this->userWithPermissions(['system_settings.view', 'system_settings.update']);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function payload(array $settings, ?string $reason = null): array
    {
        return ['settings' => $settings, 'reason' => $reason];
    }

    private function fakeAudit(): object
    {
        $audit = new class implements AuditTrail
        {
            /** @var list<array<string, mixed>> */
            public array $records = [];

            public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void
            {
                $this->records[] = compact('action', 'before', 'after', 'reason') + ['actor_id' => $actor?->getKey()];
            }
        };

        $this->app->instance(AuditTrail::class, $audit);

        return $audit;
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('settings.system.index'))->assertRedirect(route('login'));
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('settings.system.index'))->assertForbidden();
        $this->actingAs($user)->put(route('settings.system.update', 'tasks'), $this->payload(['tasks.due_soon_days' => 5]))->assertForbidden();
    }

    public function test_viewer_can_open_settings_but_not_change_them(): void
    {
        $viewer = $this->userWithPermissions(['system_settings.view']);

        $this->actingAs($viewer)
            ->get(route('settings.system.show', 'tasks'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/system')
                ->where('can_update', false)
                ->where('group.key', 'tasks'));

        $this->actingAs($viewer)
            ->put(route('settings.system.update', 'tasks'), $this->payload(['tasks.due_soon_days' => 5]))
            ->assertForbidden();

        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_unknown_group_is_not_found(): void
    {
        $this->actingAs($this->manager())->get(route('settings.system.show', 'nope'))->assertNotFound();
    }

    public function test_saving_stores_the_override_and_applies_it_to_config_immediately(): void
    {
        $admin = $this->manager();

        $this->actingAs($admin)
            ->put(route('settings.system.update', 'tasks'), $this->payload(['tasks.due_soon_days' => 7]))
            ->assertRedirect(route('settings.system.show', 'tasks'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('system_settings', ['key' => 'tasks.due_soon_days', 'value' => '7', 'updated_by' => $admin->id]);
        $this->assertSame(7, config('tasks.due_soon_days'));
        $this->assertSame(7, config('notifications.reminders.task_due_soon_days'));
        $this->assertSame(7, app(SettingsService::class)->get('tasks.due_soon_days'));
    }

    public function test_a_value_equal_to_the_default_removes_the_override(): void
    {
        $admin = $this->manager();
        $this->actingAs($admin)->put(route('settings.system.update', 'tasks'), $this->payload(['tasks.due_soon_days' => 7]));
        $this->assertDatabaseCount('system_settings', 1);

        $this->actingAs($admin)->put(route('settings.system.update', 'tasks'), $this->payload(['tasks.due_soon_days' => 3]));

        $this->assertDatabaseCount('system_settings', 0);
        $this->assertSame(3, config('tasks.due_soon_days'));
    }

    public function test_reset_restores_the_default_in_config(): void
    {
        $admin = $this->manager();
        $this->actingAs($admin)->put(route('settings.system.update', 'security'), $this->payload([
            'security.password_min_length' => 16,
            'security.session_lifetime' => 30,
        ]));
        $this->assertSame(16, config('authorization.password_min_length'));

        $this->actingAs($admin)
            ->post(route('settings.system.reset', 'security'), ['keys' => ['security.password_min_length']])
            ->assertRedirect();

        $this->assertSame(12, config('authorization.password_min_length'));
        $this->assertSame(30, config('session.lifetime'));
        $this->assertDatabaseMissing('system_settings', ['key' => 'security.password_min_length']);
        $this->assertDatabaseHas('system_settings', ['key' => 'security.session_lifetime']);
    }

    public function test_invalid_values_are_rejected_and_nothing_is_saved(): void
    {
        $this->actingAs($this->manager())
            ->put(route('settings.system.update', 'security'), $this->payload([
                'security.password_min_length' => 4,
                'security.session_lifetime' => 60,
            ]))
            ->assertSessionHasErrors(['settings.security.password_min_length']);

        // All-or-nothing: the valid sibling was not saved either.
        $this->assertDatabaseCount('system_settings', 0);
        $this->assertSame(12, config('authorization.password_min_length'));
    }

    public function test_settings_from_another_page_are_refused(): void
    {
        $this->actingAs($this->manager())
            ->put(route('settings.system.update', 'tasks'), $this->payload(['security.password_min_length' => 20]))
            ->assertSessionHasErrors('settings');

        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_unknown_setting_key_is_refused(): void
    {
        $this->actingAs($this->manager())
            ->put(route('settings.system.update', 'tasks'), $this->payload(['tasks.made_up' => 1]))
            ->assertSessionHasErrors('settings');
    }

    public function test_unsafe_upload_types_cannot_be_allowed(): void
    {
        $this->actingAs($this->manager())
            ->put(route('settings.system.update', 'uploads'), $this->payload(['uploads.task_attachments.types' => ['pdf', 'php']]))
            ->assertSessionHasErrors();

        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_working_days_are_stored_in_canonical_form(): void
    {
        $this->actingAs($this->manager())
            ->put(route('settings.system.update', 'general'), $this->payload(['company.working_days' => ['6', '1', '2', '3', '4', '5']]))
            ->assertSessionHasNoErrors();

        $this->assertSame([1, 2, 3, 4, 5, 6], config('hr.working_days'));
    }

    public function test_numbering_prefix_must_be_well_formed_and_unique(): void
    {
        $admin = $this->manager();

        $this->actingAs($admin)
            ->put(route('settings.system.update', 'numbering'), $this->payload(['numbering.project.prefix' => 'prj-1']))
            ->assertSessionHasErrors(['settings.numbering.project.prefix']);

        $this->actingAs($admin)
            ->put(route('settings.system.update', 'numbering'), $this->payload(['numbering.project.prefix' => 'TSK']))
            ->assertSessionHasErrors(['settings.numbering.project.prefix']);

        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_changed_prefix_applies_to_an_existing_counter_without_resetting_it(): void
    {
        Carbon::setTestNow('2026-10-30 09:00:00');
        $ids = app(IdSequenceService::class);

        $this->assertSame('PRJ-2026-0001', $ids->next('project'));

        $this->actingAs($this->manager())
            ->put(route('settings.system.update', 'numbering'), $this->payload([
                'numbering.project.prefix' => 'PROJ',
                'numbering.project.padding' => 5,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('PROJ-2026-00002', $ids->next('project'));
    }

    public function test_every_change_is_reported_to_the_central_audit_trail_with_who_and_why(): void
    {
        $audit = $this->fakeAudit();
        $admin = $this->manager();

        $this->actingAs($admin)->put(
            route('settings.system.update', 'tasks'),
            $this->payload(['tasks.due_soon_days' => 5], 'Teams asked for earlier warnings'),
        );

        $this->assertCount(1, $audit->records);
        $this->assertSame('system_settings.updated', $audit->records[0]['action']);
        $this->assertSame($admin->id, $audit->records[0]['actor_id']);
        $this->assertSame('Teams asked for earlier warnings', $audit->records[0]['reason']);
        $this->assertSame(3, $audit->records[0]['before']['value']);
        $this->assertSame(5, $audit->records[0]['after']['value']);

        $this->actingAs($admin)->post(route('settings.system.reset', 'tasks'), ['keys' => ['tasks.due_soon_days']]);

        $this->assertSame('system_settings.reset', $audit->records[1]['action']);
        $this->assertSame(5, $audit->records[1]['before']['value']);
        $this->assertSame(3, $audit->records[1]['after']['value']);
    }

    public function test_saving_unchanged_values_records_nothing(): void
    {
        $audit = $this->fakeAudit();

        $this->actingAs($this->manager())
            ->put(route('settings.system.update', 'tasks'), $this->payload(['tasks.due_soon_days' => 3]));

        $this->assertSame([], $audit->records);
        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_a_corrupt_stored_value_never_reaches_the_running_configuration(): void
    {
        SystemSetting::query()->create(['key' => 'security.password_min_length', 'value' => '2']);
        SystemSetting::query()->create(['key' => 'tasks.due_soon_days', 'value' => '"soon"']);

        app(SettingsService::class)->applyToConfig();

        $this->assertSame(12, config('authorization.password_min_length'));
        $this->assertSame(3, config('tasks.due_soon_days'));
        $this->assertFalse(app(SettingsService::class)->isCustomized('security.password_min_length'));
    }

    public function test_every_setting_overrides_a_config_value_that_still_exists(): void
    {
        // Guards against a module renaming or removing a config key: the setting would silently do nothing.
        foreach (app(SettingsRegistry::class)->all() as $definition) {
            foreach ($definition->paths as $path) {
                $this->assertNotNull(config($path), "Setting [{$definition->key}] overrides missing config path [{$path}].");
            }
        }
    }

    public function test_numbering_page_lists_crm_record_types_with_readable_names(): void
    {
        $this->actingAs($this->manager())
            ->get(route('settings.system.show', 'numbering'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings', fn ($settings) => collect($settings)->contains(
                    fn ($row) => $row['key'] === 'numbering.crm_lead.prefix' && $row['label'] === 'CRM lead prefix',
                )));
    }

    public function test_status_page_reports_environment_checks(): void
    {
        $this->actingAs($this->manager())
            ->get(route('settings.system.show', 'status'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/system')
                ->where('group.key', 'status')
                ->has('health.checks')
                ->has('health.environment'));
    }

    public function test_login_lockout_follows_the_configured_attempt_limit(): void
    {
        app(SettingsService::class)->update(['security.login_max_attempts' => 3], null);

        $user = User::factory()->create(['email' => 'lock@example.com']);

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_can_update_performance_settings(): void
    {
        $admin = $this->manager();

        $this->actingAs($admin)
            ->put(route('settings.system.update', 'performance'), $this->payload([
                'performance.min_consideration_chars' => 30,
                'performance.goal_weight_limit' => 120,
                'performance.rating_label_1' => 'Unsatisfactory',
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(SettingsService::class);
        $this->assertSame(30, $settings->get('performance.min_consideration_chars'));
        $this->assertSame(120, $settings->get('performance.goal_weight_limit'));
        $this->assertSame('Unsatisfactory', $settings->get('performance.rating_label_1'));
    }

    public function test_can_update_crm_sla_and_qualification_settings(): void
    {
        $admin = $this->manager();

        $this->actingAs($admin)
            ->put(route('settings.system.update', 'crm'), $this->payload([
                'crm.lead_first_response_target_minutes' => 90,
                'crm.follow_up_default_due_days' => 4,
                'crm.qualification_required_fields' => ['email', 'phone'],
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(SettingsService::class);
        $this->assertSame(90, $settings->get('crm.lead_first_response_target_minutes'));
        $this->assertSame(4, $settings->get('crm.follow_up_default_due_days'));
        $this->assertSame(['email', 'phone'], $settings->get('crm.qualification_required_fields'));
    }

    public function test_can_update_customer_documents_upload_settings(): void
    {
        $admin = $this->manager();

        $this->actingAs($admin)
            ->put(route('settings.system.update', 'uploads'), $this->payload([
                'uploads.customer_documents.max_kb' => 20480,
                'uploads.customer_documents.types' => ['pdf', 'png', 'jpg'],
            ]))
            ->assertSessionHasNoErrors();

        $settings = app(SettingsService::class);
        $this->assertSame(20480, $settings->get('uploads.customer_documents.max_kb'));
        $this->assertEqualsCanonicalizing(['pdf', 'png', 'jpg'], $settings->get('uploads.customer_documents.types'));
    }
}
