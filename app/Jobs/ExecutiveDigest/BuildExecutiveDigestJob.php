<?php

namespace App\Jobs\ExecutiveDigest;

use App\Models\ExecutiveDigestDelivery;
use App\Models\ExecutiveDigestRun;
use App\Services\ExecutiveDigest\ExecutiveDigestRecipientResolver;
use App\Services\ExecutiveDigest\ExecutiveDigestSettingsService;
use App\Services\ExecutiveDigest\ExecutiveDigestSnapshotBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class BuildExecutiveDigestJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $runId) {}

    public function uniqueId(): string
    {
        return (string) $this->runId;
    }

    public function handle(
        ExecutiveDigestSettingsService $settings,
        ExecutiveDigestRecipientResolver $recipients,
        ExecutiveDigestSnapshotBuilder $snapshots,
    ): void {
        $run = ExecutiveDigestRun::query()->findOrFail($this->runId);
        $setting = $settings->current();

        if (! $run->snapshot_generated_at) {
            $tz = $run->timezone ?? $settings->timezone();
            $nowInTz = CarbonImmutable::now($tz);
            $date = $run->report_date->toDateString() === $nowInTz->toDateString()
                ? $nowInTz
                : CarbonImmutable::parse($run->report_date->toDateString().' '.substr((string) $setting->send_at, 0, 5), $tz);
            $snapshot = $snapshots->build($date, $setting);
            $resolvedRecipients = $recipients->resolve($setting);

            DB::transaction(function () use ($run, $snapshot, $resolvedRecipients): void {
                $lockedRun = ExecutiveDigestRun::query()->lockForUpdate()->findOrFail($run->id);

                if ($lockedRun->snapshot_generated_at === null) {
                    $lockedRun->update([
                        'snapshot' => $snapshot,
                        'snapshot_generated_at' => now(),
                        'status' => $resolvedRecipients->isEmpty()
                            ? ExecutiveDigestRun::STATUS_NO_RECIPIENTS
                            : ExecutiveDigestRun::STATUS_READY,
                    ]);

                    foreach ($resolvedRecipients as $recipient) {
                        ExecutiveDigestDelivery::query()->firstOrCreate(
                            [
                                'executive_digest_run_id' => $lockedRun->id,
                                'email' => mb_strtolower($recipient->email),
                            ],
                            [
                                'user_id' => $recipient->id,
                                'status' => ExecutiveDigestDelivery::STATUS_QUEUED,
                            ],
                        );
                    }
                }
            });

            $run->refresh();
        }

        if ($run->status === ExecutiveDigestRun::STATUS_NO_RECIPIENTS) {
            return;
        }

        foreach ($run->deliveries()
            ->where(function ($query): void {
                $query->where('status', ExecutiveDigestDelivery::STATUS_QUEUED)
                    ->orWhere(function ($failed): void {
                        $failed->where('status', ExecutiveDigestDelivery::STATUS_FAILED)
                            ->where('attempts', '<', 5);
                    });
            })
            ->orderBy('id')
            ->get() as $delivery) {
            SendExecutiveDigestDeliveryJob::dispatch($delivery->id)->afterCommit();
        }
    }

    public function failed(?Throwable $exception): void
    {
        ExecutiveDigestRun::query()
            ->whereKey($this->runId)
            ->whereNotIn('status', [
                ExecutiveDigestRun::STATUS_COMPLETED,
                ExecutiveDigestRun::STATUS_NO_RECIPIENTS,
            ])
            ->update([
                'status' => ExecutiveDigestRun::STATUS_FAILED,
                'last_error' => $exception?->getMessage(),
            ]);
    }
}
