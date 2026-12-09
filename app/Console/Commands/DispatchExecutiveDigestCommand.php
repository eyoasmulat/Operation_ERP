<?php

namespace App\Console\Commands;

use App\Jobs\ExecutiveDigest\BuildExecutiveDigestJob;
use App\Jobs\ExecutiveDigest\SendExecutiveDigestDeliveryJob;
use App\Models\ExecutiveDigestDelivery;
use App\Models\ExecutiveDigestRun;
use App\Services\ExecutiveDigest\ExecutiveDigestSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

#[Signature('executive-digest:dispatch')]
#[Description('Queue the executive awareness digest when its configured local send time is due.')]
class DispatchExecutiveDigestCommand extends Command
{
    public function handle(ExecutiveDigestSettingsService $settings): int
    {
        $timezone = $settings->timezone();
        $now = CarbonImmutable::now($timezone);

        $run = ExecutiveDigestRun::query()->whereDate('report_date', $now->toDateString())->first();
        $isDue = $settings->isDue($now);

        if ($run === null && ! $isDue) {
            return self::SUCCESS;
        }

        if ($run === null) {
            try {
                $run = ExecutiveDigestRun::query()->create([
                    'report_date' => $now->toDateString(),
                    'timezone' => $timezone,
                    'status' => ExecutiveDigestRun::STATUS_QUEUED,
                ]);
            } catch (UniqueConstraintViolationException) {
                $run = ExecutiveDigestRun::query()
                    ->whereDate('report_date', $now->toDateString())
                    ->firstOrFail();
            }
        }

        if (in_array($run->status, [
            ExecutiveDigestRun::STATUS_COMPLETED,
            ExecutiveDigestRun::STATUS_NO_RECIPIENTS,
        ], true)) {
            return self::SUCCESS;
        }

        $shouldBuild = $run->snapshot_generated_at === null || $run->status === ExecutiveDigestRun::STATUS_FAILED;
        if ($shouldBuild) {
            BuildExecutiveDigestJob::dispatch($run->id)->afterCommit();
        }

        $retryAfter = (int) config('queue.connections.'.config('queue.default').'.retry_after', 90);
        $staleBefore = now()->subSeconds(max(15, $retryAfter - 15));
        $recoverableDeliveries = $run->deliveries()
            ->where(function ($query) use ($staleBefore): void {
                $query->where(function ($failed): void {
                    $failed->where('status', ExecutiveDigestDelivery::STATUS_FAILED)
                        ->where('attempts', '<', 5);
                })->orWhere(function ($stale) use ($staleBefore): void {
                    $stale->where('status', ExecutiveDigestDelivery::STATUS_SENDING)
                        ->where('attempts', '<', 5)
                        ->where('claimed_at', '<=', $staleBefore);
                });
            })
            ->orderBy('id')
            ->get();

        foreach ($recoverableDeliveries as $delivery) {
            SendExecutiveDigestDeliveryJob::dispatch($delivery->id)->afterCommit();
        }

        if ($shouldBuild || $recoverableDeliveries->isNotEmpty()) {
            $this->info("Executive digest processing queued for {$now->toDateString()}.");
        }

        return self::SUCCESS;
    }
}
