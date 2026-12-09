<?php

namespace App\Jobs\Messaging;

use App\Models\EmployeeMorningBriefingDelivery;
use App\Models\User;
use App\Models\UserMessagingChannel;
use App\Services\Messaging\EmployeeMorningBriefingBuilder;
use App\Services\Messaging\MessagingManager;
use App\Services\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendEmployeeMorningBriefingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public int $timeout = 45;

    public function __construct(
        public readonly int $deliveryId,
    ) {}

    public function handle(
        EmployeeMorningBriefingBuilder $builder,
        MessagingManager $messaging,
        SettingsService $systemSettings,
    ): void {
        $claimed = DB::transaction(function (): ?EmployeeMorningBriefingDelivery {
            $delivery = EmployeeMorningBriefingDelivery::query()->lockForUpdate()->findOrFail($this->deliveryId);

            if ($delivery->status === EmployeeMorningBriefingDelivery::STATUS_SENT) {
                return null;
            }

            if ($delivery->attempts >= 5) {
                $delivery->update(['status' => EmployeeMorningBriefingDelivery::STATUS_FAILED]);

                return null;
            }

            if (
                $delivery->status === EmployeeMorningBriefingDelivery::STATUS_SENDING
                && $delivery->claimed_at?->greaterThan(now()->subSeconds(75))
            ) {
                return null;
            }

            $delivery->update([
                'status' => EmployeeMorningBriefingDelivery::STATUS_SENDING,
                'claimed_at' => now(),
                'attempts' => $delivery->attempts + 1,
                'last_error' => null,
            ]);

            return $delivery->fresh();
        });

        if ($claimed === null) {
            return;
        }

        $user = User::query()->whereKey($claimed->user_id)->whereNull('deactivated_at')->first();
        $channel = UserMessagingChannel::query()
            ->where('user_id', $claimed->user_id)
            ->where('channel', $claimed->channel)
            ->first();

        if ($user === null || $channel === null || ! $channel->isConnected() || ! $channel->daily_briefing_enabled) {
            $claimed->update(['status' => EmployeeMorningBriefingDelivery::STATUS_SKIPPED]);

            return;
        }

        $driver = $messaging->driver($claimed->channel);
        if (! $driver->isEnabled()) {
            $claimed->update([
                'status' => EmployeeMorningBriefingDelivery::STATUS_SKIPPED,
                'last_error' => "Channel [{$claimed->channel}] is currently disabled.",
            ]);

            return;
        }

        $tz = (string) ($systemSettings->get('company.timezone') ?: config('hr.timezone', 'Africa/Addis_Ababa'));
        $now = CarbonImmutable::now($tz);
        $briefing = $builder->build($user, $now);

        $html = $builder->formatTelegramHtml($briefing);
        $button = ['label' => '📋 Open My Tasks', 'url' => url('/tasks?mine=1')];

        try {
            $result = $claimed->channel === UserMessagingChannel::CHANNEL_WHATSAPP
                ? $driver->sendTemplate(
                    externalId: (string) $channel->external_id,
                    templateName: (string) config('messaging.whatsapp.task_digest_template', 'daily_employee_briefing'),
                    bodyParameters: $builder->formatWhatsAppParameters($briefing),
                    fallbackHtml: $html,
                    actionButton: $button,
                )
                : $driver->sendMessage(
                    externalId: (string) $channel->external_id,
                    htmlBody: $html,
                    actionButton: $button,
                );

            if ($result->sent) {
                $claimed->update([
                    'status' => EmployeeMorningBriefingDelivery::STATUS_SENT,
                    'sent_at' => now(),
                    'provider_message_id' => $result->providerMessageId,
                ]);

                return;
            }

            if ($result->skipped) {
                $claimed->update([
                    'status' => EmployeeMorningBriefingDelivery::STATUS_SKIPPED,
                    'last_error' => $result->error,
                ]);

                return;
            }

            if ($result->blockedByUser) {
                $channel->update(['verified_at' => null, 'daily_briefing_enabled' => false]);
                $claimed->update([
                    'status' => EmployeeMorningBriefingDelivery::STATUS_SKIPPED,
                    'last_error' => $result->error,
                ]);

                return;
            }

            throw new RuntimeException($result->error ?? 'Morning briefing delivery failed.');
        } catch (Throwable $exception) {
            $claimed->update([
                'status' => EmployeeMorningBriefingDelivery::STATUS_FAILED,
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            Log::error('Employee morning briefing delivery failed.', [
                'delivery_id' => $claimed->id,
                'user_id' => $claimed->user_id,
                'channel' => $claimed->channel,
                'exception' => $exception,
            ]);

            throw $exception;
        }
    }
}
