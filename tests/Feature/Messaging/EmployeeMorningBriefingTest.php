<?php

namespace Tests\Feature\Messaging;

use App\Authorization\DataScope;
use App\Enums\Finance\ExpenseStatus;
use App\Jobs\Messaging\SendEmployeeMorningBriefingJob;
use App\Jobs\Messaging\SendExternalChannelMessageJob;
use App\Models\EmployeeMorningBriefingDelivery;
use App\Models\FinanceExpense;
use App\Models\Meeting;
use App\Models\NotificationPreference;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\User;
use App\Models\UserMessagingChannel;
use App\Models\WeeklyPlan;
use App\Services\Messaging\EmployeeMorningBriefingBuilder;
use App\Services\Messaging\TelegramBotDriver;
use App\Services\Messaging\WhatsAppCloudDriver;
use App\Services\Notifications\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeeMorningBriefingTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncPermissions();
    }

    public function test_telegram_driver_sends_html_with_inline_button_and_detects_blocked_user(): void
    {
        config()->set('messaging.telegram.enabled', true);
        config()->set('messaging.telegram.bot_token', 'test-bot-token');
        config()->set('messaging.telegram.api_base', 'https://api.telegram.test');

        Http::fake([
            'https://api.telegram.test/bottest-bot-token/sendMessage' => Http::sequence()
                ->push(['ok' => true, 'result' => ['message_id' => 98765]], 200)
                ->push(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403),
        ]);

        $driver = app(TelegramBotDriver::class);
        $ok = $driver->sendMessage('123456', '<b>Good morning!</b>', [
            'label' => 'Open Tasks',
            'url' => 'https://erp.example.com/tasks?mine=1',
        ]);

        $this->assertTrue($ok->sent);
        $this->assertSame('98765', $ok->providerMessageId);

        Http::assertSent(function (HttpRequest $req): bool {
            return $req->url() === 'https://api.telegram.test/bottest-bot-token/sendMessage'
                && $req['chat_id'] === '123456'
                && $req['parse_mode'] === 'HTML'
                && $req['reply_markup']['inline_keyboard'][0][0]['text'] === 'Open Tasks';
        });

        $blocked = $driver->sendMessage('123456', '<b>Test</b>');
        $this->assertFalse($blocked->sent);
        $this->assertTrue($blocked->blockedByUser);
    }

    public function test_whatsapp_driver_respects_feature_flag_and_sends_meta_template_payload(): void
    {
        config()->set('messaging.whatsapp.enabled', false);
        config()->set('messaging.whatsapp.send_mode', 'template');
        $driver = app(WhatsAppCloudDriver::class);
        $skipped = $driver->sendTemplate('+251911223344', 'daily_employee_briefing', ['Nadia', '2', '1', '1 meeting today']);
        $this->assertTrue($skipped->skipped);

        config()->set('messaging.whatsapp.enabled', true);
        config()->set('messaging.whatsapp.phone_number_id', '555000111');
        config()->set('messaging.whatsapp.access_token', 'meta-secret');
        config()->set('messaging.whatsapp.api_base', 'https://graph.facebook.test');
        config()->set('messaging.whatsapp.api_version', 'v21.0');

        Http::fake([
            'https://graph.facebook.test/v21.0/555000111/messages' => Http::response([
                'messages' => [['id' => 'wamid.abc123']],
            ], 200),
        ]);

        $sent = $driver->sendTemplate('+251911223344', 'daily_employee_briefing', ['Nadia', '2', '1', '1 meeting today']);
        $this->assertTrue($sent->sent);
        $this->assertSame('wamid.abc123', $sent->providerMessageId);

        Http::assertSent(function (HttpRequest $req): bool {
            return $req->hasHeader('Authorization', 'Bearer meta-secret')
                && $req['messaging_product'] === 'whatsapp'
                && $req['to'] === '251911223344'
                && $req['type'] === 'template'
                && $req['template']['name'] === 'daily_employee_briefing'
                && count($req['template']['components'][0]['parameters']) === 4;
        });
    }

    public function test_telegram_one_click_deep_link_and_webhook_secret_verification(): void
    {
        config()->set('messaging.telegram.enabled', true);
        config()->set('messaging.telegram.bot_token', 'test-bot-token');
        config()->set('messaging.telegram.bot_username', 'OperationErpBot');
        config()->set('messaging.telegram.webhook_secret', 'super-secret-header');
        config()->set('messaging.telegram.api_base', 'https://api.telegram.test');

        Http::fake([
            'https://api.telegram.test/bottest-bot-token/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 11]], 200),
        ]);

        $user = User::factory()->create(['name' => 'Nadia Karim']);

        $start = $this->actingAs($user)
            ->postJson('/notifications/messaging/telegram/start')
            ->assertOk()
            ->json();

        $this->assertStringStartsWith('https://t.me/OperationErpBot?start=', $start['deep_link']);
        $token = substr((string) $start['deep_link'], strlen('https://t.me/OperationErpBot?start='));

        // Wrong webhook secret is strictly forbidden
        $this->postJson('/webhooks/telegram', [
            'message' => ['chat' => ['id' => 778899], 'text' => "/start {$token}"],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])
            ->assertForbidden();

        // Valid webhook links the user's chat_id and clears the single-use token
        $this->postJson('/webhooks/telegram', [
            'message' => [
                'chat' => ['id' => 778899],
                'from' => ['username' => 'nadiak'],
                'text' => "/start {$token}",
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'super-secret-header'])
            ->assertOk()
            ->assertJson(['ok' => true, 'linked' => true]);

        $channel = UserMessagingChannel::query()
            ->where('user_id', $user->id)
            ->where('channel', UserMessagingChannel::CHANNEL_TELEGRAM)
            ->firstOrFail();

        $this->assertTrue($channel->isConnected());
        $this->assertSame('778899', $channel->external_id);
        $this->assertSame('@nadiak', $channel->display_handle);
        $this->assertNull($channel->link_token_hash);
    }

    public function test_morning_briefing_respects_user_permissions_deduplicates_tasks_and_greets_quiet_days(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $employee = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        $employee->update(['name' => 'Abel Tesfaye']);

        $manager = $this->userWithPermissions(['tasks.view', 'weekly_plans.approve_plan', 'finance_expenses.approve'], DataScope::All);
        $manager->update(['name' => 'Selamawit Bekele']);

        $now = CarbonImmutable::parse('2026-12-03 07:30:00', 'Africa/Addis_Ababa');

        // Overdue critical task (should appear ONLY in Overdue, not duplicated in High-Priority In Progress)
        Task::factory()->create([
            'assignee_user_id' => $employee->id,
            'organizational_unit_id' => $unit->id,
            'title' => 'Fix payroll rounding',
            'priority' => 'critical',
            'status' => 'in_progress',
            'due_date' => '2026-12-01',
        ]);
        // Due today task
        Task::factory()->create([
            'assignee_user_id' => $employee->id,
            'organizational_unit_id' => $unit->id,
            'title' => 'Prepare Q4 slides',
            'priority' => 'medium',
            'status' => 'todo',
            'due_date' => '2026-12-03',
        ]);
        // High-priority in-progress due next week
        Task::factory()->create([
            'assignee_user_id' => $employee->id,
            'organizational_unit_id' => $unit->id,
            'title' => 'Migrate backup cluster',
            'priority' => 'high',
            'status' => 'in_progress',
            'due_date' => '2026-12-10',
        ]);
        // Today's meeting for employee
        Meeting::factory()->create([
            'organizational_unit_id' => $unit->id,
            'organizer_user_id' => $employee->id,
            'title' => 'Daily Delivery Standup',
            'starts_at' => $now->setTime(9, 30),
            'status' => 'scheduled',
        ]);

        // Pending manager approvals (employee must NOT see these; manager MUST see them)
        WeeklyPlan::factory()->create(['status' => 'submitted']);
        FinanceExpense::query()->create([
            'expense_number' => 'EXP-TEST-99',
            'submitted_by_user_id' => $employee->id,
            'title' => 'Taxi receipt',
            'category' => 'travel',
            'expense_date' => '2026-12-02',
            'amount' => 500,
            'currency' => 'ETB',
            'status' => ExpenseStatus::Submitted->value,
        ]);

        $builder = app(EmployeeMorningBriefingBuilder::class);

        $empBriefing = $builder->build($employee, $now);
        $this->assertSame(1, $empBriefing['tasks']['overdue_count']);
        $this->assertSame(1, $empBriefing['tasks']['due_today_count']);
        $this->assertSame(1, $empBriefing['tasks']['high_in_progress_count']);
        $this->assertCount(1, $empBriefing['meetings']);
        $this->assertSame([], $empBriefing['approvals']);

        $empHtml = $builder->formatTelegramHtml($empBriefing);
        $this->assertStringContainsString('Good morning, Abel!', $empHtml);
        $this->assertStringContainsString('Fix payroll rounding', $empHtml);
        $this->assertStringContainsString('Daily Delivery Standup', $empHtml);
        $this->assertStringNotContainsString('Pending Your Review', $empHtml);

        // Manager with 0 tasks gets a friendly "All clear" greeting PLUS their permitted approval queues
        $mgrBriefing = $builder->build($manager, $now);
        $this->assertSame(0, $mgrBriefing['tasks']['overdue_count']);
        $this->assertSame(1, $mgrBriefing['approvals']['Weekly plans']);
        $this->assertSame(1, $mgrBriefing['approvals']['Expense claims']);

        $mgrHtml = $builder->formatTelegramHtml($mgrBriefing);
        $this->assertStringContainsString('Good morning, Selamawit!', $mgrHtml);
        $this->assertStringContainsString('All clear', $mgrHtml);
        $this->assertStringContainsString('Pending Your Review', $mgrHtml);
    }

    public function test_daily_dispatch_is_idempotent_and_dispatcher_queues_external_channel_alerts(): void
    {
        config()->set('messaging.telegram.enabled', true);
        config()->set('messaging.telegram.bot_token', 'test-bot-token');
        config()->set('messaging.telegram.api_base', 'https://api.telegram.test');

        Http::fake([
            'https://api.telegram.test/bottest-bot-token/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        $optedIn = User::factory()->create(['name' => 'Hana Girma']);
        $optedOut = User::factory()->create(['name' => 'Dawit Alemu']);

        UserMessagingChannel::query()->create([
            'user_id' => $optedIn->id,
            'channel' => UserMessagingChannel::CHANNEL_TELEGRAM,
            'external_id' => '10001',
            'display_handle' => '@hana',
            'verified_at' => now(),
            'daily_briefing_enabled' => true,
        ]);
        UserMessagingChannel::query()->create([
            'user_id' => $optedOut->id,
            'channel' => UserMessagingChannel::CHANNEL_TELEGRAM,
            'external_id' => '10002',
            'display_handle' => '@dawit',
            'verified_at' => now(),
            'daily_briefing_enabled' => false,
        ]);

        // Dispatch command runs synchronously with fake HTTP -> sends once, second run is idempotent
        $this->artisan('messaging:dispatch-morning-briefings')->assertSuccessful();
        $this->assertDatabaseCount('employee_morning_briefing_deliveries', 1);
        $this->assertDatabaseHas('employee_morning_briefing_deliveries', [
            'user_id' => $optedIn->id,
            'channel' => 'telegram',
            'status' => EmployeeMorningBriefingDelivery::STATUS_SENT,
            'provider_message_id' => '42',
        ]);

        // Re-running same day must not queue or send again
        Queue::fake([SendEmployeeMorningBriefingJob::class]);
        $this->artisan('messaging:dispatch-morning-briefings')->assertSuccessful();
        Queue::assertNothingPushed();

        // NotificationDispatcher queues SendExternalChannelMessageJob when user enables telegram for an event
        Queue::fake([SendExternalChannelMessageJob::class]);
        NotificationPreference::query()->create([
            'user_id' => $optedIn->id,
            'event_key' => 'task.assigned',
            'channel' => 'telegram',
            'enabled' => true,
        ]);

        app(NotificationDispatcher::class)->send(
            eventKey: 'task.assigned',
            recipients: [$optedIn],
            title: 'New task assigned',
            body: 'Please review Q4 deliverables.',
            url: '/tasks/1',
        );

        Queue::assertPushed(SendExternalChannelMessageJob::class, fn (SendExternalChannelMessageJob $job): bool => $job->userId === $optedIn->id && $job->channel === 'telegram');
    }

    public function test_whatsapp_cloud_driver_supports_freeform_text_mode(): void
    {
        config()->set('messaging.whatsapp.enabled', true);
        config()->set('messaging.whatsapp.send_mode', 'text');
        config()->set('messaging.whatsapp.phone_number_id', '999888777');
        config()->set('messaging.whatsapp.access_token', 'meta-secret');
        config()->set('messaging.whatsapp.api_base', 'https://graph.facebook.test');
        config()->set('messaging.whatsapp.api_version', 'v21.0');

        Http::fake([
            'https://graph.facebook.test/v21.0/999888777/messages' => Http::response([
                'messages' => [['id' => 'wamid.text123']],
            ], 200),
        ]);

        $driver = app(WhatsAppCloudDriver::class);
        $result = $driver->sendTemplate(
            externalId: '+251 911 223 344',
            templateName: 'daily_employee_briefing',
            bodyParameters: ['Abel', '1', '2', 'All clear'],
            fallbackHtml: "☀️ <b>Good morning, Abel!</b>\n<i>1 overdue task</i>",
            actionButton: ['label' => '📋 Open My Tasks', 'url' => 'https://erp.test/tasks?mine=1'],
        );

        $this->assertTrue($result->sent);
        $this->assertSame('wamid.text123', $result->providerMessageId);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://graph.facebook.test/v21.0/999888777/messages'
                && $request['type'] === 'text'
                && $request['to'] === '251911223344'
                && str_contains((string) ($request['text']['body'] ?? ''), '*Good morning, Abel!*')
                && str_contains((string) ($request['text']['body'] ?? ''), '_1 overdue task_')
                && str_contains((string) ($request['text']['body'] ?? ''), 'https://erp.test/tasks?mine=1');
        });
    }
}
