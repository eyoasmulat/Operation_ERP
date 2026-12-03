<?php

namespace App\Console\Commands;

use App\Jobs\Messaging\SendEmployeeMorningBriefingJob;
use App\Models\EmployeeMorningBriefingDelivery;
use App\Models\UserMessagingChannel;
use App\Services\Messaging\MessagingManager;
use App\Services\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

#[Signature('messaging:dispatch-morning-briefings')]
#[Description('Queue daily personalized good-morning task briefings for opted-in employees via Telegram and WhatsApp.')]
class DispatchEmployeeMorningBriefingsCommand extends Command
{
    public function handle(MessagingManager $messaging, SettingsService $systemSettings): int
    {
        $tz = (string) ($systemSettings->get('company.timezone') ?: config('hr.timezone', 'Africa/Addis_Ababa'));
        $today = CarbonImmutable::now($tz)->toDateString();

        $channels = UserMessagingChannel::query()
            ->whereNotNull('verified_at')
            ->whereNotNull('external_id')
            ->where('daily_briefing_enabled', true)
            ->whereHas('user', fn ($q) => $q->whereNull('deactivated_at'))
            ->orderBy('id')
            ->get();

        $queued = 0;

        foreach ($channels as $channel) {
            if (! $messaging->isChannelEnabled($channel->channel)) {
                continue;
            }

            $delivery = EmployeeMorningBriefingDelivery::query()
                ->whereDate('report_date', $today)
                ->where('user_id', $channel->user_id)
                ->where('channel', $channel->channel)
                ->first();

            if ($delivery === null) {
                try {
                    $delivery = EmployeeMorningBriefingDelivery::query()->create([
                        'report_date' => $today,
                        'user_id' => $channel->user_id,
                        'channel' => $channel->channel,
                        'external_id' => $channel->external_id,
                        'status' => EmployeeMorningBriefingDelivery::STATUS_QUEUED,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    $delivery = EmployeeMorningBriefingDelivery::query()
                        ->whereDate('report_date', $today)
                        ->where('user_id', $channel->user_id)
                        ->where('channel', $channel->channel)
                        ->firstOrFail();
                }
            }

            $needsDispatch = $delivery->status === EmployeeMorningBriefingDelivery::STATUS_QUEUED
                || ($delivery->status === EmployeeMorningBriefingDelivery::STATUS_FAILED && $delivery->attempts < 5)
                || ($delivery->status === EmployeeMorningBriefingDelivery::STATUS_SENDING && $delivery->attempts < 5 && $delivery->claimed_at?->lte(now()->subSeconds(75)));

            if ($needsDispatch) {
                SendEmployeeMorningBriefingJob::dispatch($delivery->id)->afterCommit();
                $queued++;
            }
        }

        $this->info("Queued {$queued} employee morning briefing(s) for {$today}.");

        return self::SUCCESS;
    }
}
