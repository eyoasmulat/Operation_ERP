<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\UserMessagingChannel;
use App\Services\Messaging\EmployeeMorningBriefingBuilder;
use App\Services\Messaging\MessagingManager;
use App\Services\Messaging\TelegramLinkingService;
use App\Services\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MessagingChannelController extends Controller
{
    public function __construct(
        private readonly TelegramLinkingService $telegramLinking,
        private readonly EmployeeMorningBriefingBuilder $briefingBuilder,
        private readonly MessagingManager $messaging,
        private readonly SettingsService $systemSettings,
    ) {}

    public function startTelegram(Request $request): JsonResponse
    {
        $payload = $this->telegramLinking->createLinkToken($request->user());

        return response()->json($payload);
    }

    public function verifyTelegram(Request $request): RedirectResponse
    {
        $linked = $this->telegramLinking->verifyPendingLinkViaPolling($request->user());

        if ($linked) {
            return back()->with('success', 'Telegram connected! You will now receive your morning briefing.');
        }

        if ($error = $this->telegramLinking->lastConnectionError()) {
            return back()->with('error', $error);
        }

        return back()->with('warning', 'Could not detect /start yet. Tap Start in Telegram and click Verify again.');
    }

    public function saveWhatsApp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+?[1-9]\d{7,14}$/'],
            'daily_briefing_enabled' => ['nullable', 'boolean'],
        ]);

        $normalized = '+'.ltrim(preg_replace('/[^\d+]/', '', (string) $validated['phone']) ?? '', '+');

        UserMessagingChannel::query()->updateOrCreate(
            [
                'user_id' => $request->user()->getKey(),
                'channel' => UserMessagingChannel::CHANNEL_WHATSAPP,
            ],
            [
                'external_id' => $normalized,
                'display_handle' => $normalized,
                'verified_at' => now(),
                'daily_briefing_enabled' => (bool) ($validated['daily_briefing_enabled'] ?? true),
            ],
        );

        return back()->with('success', 'WhatsApp number saved for morning briefings.');
    }

    public function toggleBriefing(Request $request, string $channel): RedirectResponse
    {
        abort_unless(in_array($channel, UserMessagingChannel::CHANNELS, true), 404);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $link = UserMessagingChannel::query()
            ->where('user_id', $request->user()->getKey())
            ->where('channel', $channel)
            ->firstOrFail();

        $link->update(['daily_briefing_enabled' => (bool) $validated['enabled']]);

        return back()->with('success', $validated['enabled']
            ? 'Daily morning briefing enabled.'
            : 'Daily morning briefing paused.');
    }

    public function disconnect(Request $request, string $channel): RedirectResponse
    {
        abort_unless(in_array($channel, UserMessagingChannel::CHANNELS, true), 404);

        UserMessagingChannel::query()
            ->where('user_id', $request->user()->getKey())
            ->where('channel', $channel)
            ->delete();

        return back()->with('status', ucfirst($channel).' disconnected.');
    }

    public function sendTestBriefing(Request $request, string $channel): RedirectResponse
    {
        abort_unless(in_array($channel, UserMessagingChannel::CHANNELS, true), 404);

        $link = UserMessagingChannel::query()
            ->where('user_id', $request->user()->getKey())
            ->where('channel', $channel)
            ->first();

        if ($link === null || ! $link->isConnected()) {
            return back()->with('error', 'Connect '.ucfirst($channel).' before sending a test briefing.');
        }

        $driver = $this->messaging->driver($channel);
        if (! $driver->isEnabled()) {
            return back()->with('warning', ucfirst($channel).' delivery is currently disabled in server configuration.');
        }

        $tz = (string) ($this->systemSettings->get('company.timezone') ?: config('hr.timezone', 'Africa/Addis_Ababa'));
        $briefing = $this->briefingBuilder->build($request->user(), CarbonImmutable::now($tz));
        $html = $this->briefingBuilder->formatTelegramHtml($briefing);
        $button = ['label' => '📋 Open My Tasks', 'url' => url('/tasks?mine=1')];

        $result = $channel === UserMessagingChannel::CHANNEL_WHATSAPP
            ? $driver->sendTemplate(
                externalId: (string) $link->external_id,
                templateName: (string) config('messaging.whatsapp.task_digest_template', 'daily_employee_briefing'),
                bodyParameters: $this->briefingBuilder->formatWhatsAppParameters($briefing),
                fallbackHtml: $html,
                actionButton: $button,
            )
            : $driver->sendMessage((string) $link->external_id, $html, $button);

        if ($result->sent) {
            return back()->with('success', 'Test morning briefing sent to your '.ucfirst($channel).'!');
        }

        return back()->with('error', $result->error ?? 'Could not send test briefing.');
    }
}
