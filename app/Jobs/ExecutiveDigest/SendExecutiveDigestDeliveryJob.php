<?php

namespace App\Jobs\ExecutiveDigest;

use App\Mail\ExecutiveDigestMail;
use App\Models\ExecutiveDigestDelivery;
use App\Models\ExecutiveDigestRun;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendExecutiveDigestDeliveryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public int $timeout = 60;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(): void
    {
        $claimed = DB::transaction(function (): ?ExecutiveDigestDelivery {
            $delivery = ExecutiveDigestDelivery::query()->lockForUpdate()->findOrFail($this->deliveryId);

            if ($delivery->status === ExecutiveDigestDelivery::STATUS_SENT) {
                return null;
            }

            if ($delivery->attempts >= 5) {
                $delivery->update(['status' => ExecutiveDigestDelivery::STATUS_FAILED]);

                return null;
            }

            if (
                $delivery->status === ExecutiveDigestDelivery::STATUS_SENDING
                && $delivery->claimed_at?->greaterThan(now()->subSeconds($this->claimTimeout()))
            ) {
                return null;
            }

            $delivery->update([
                'status' => ExecutiveDigestDelivery::STATUS_SENDING,
                'claimed_at' => now(),
                'attempts' => $delivery->attempts + 1,
                'last_error' => null,
            ]);

            return $delivery->fresh(['run']);
        });

        if ($claimed === null) {
            return;
        }

        if (
            $claimed->user_id === null
            || ($user = User::query()->whereKey($claimed->user_id)->whereNull('deactivated_at')->first()) === null
            || ! $user->can('executive_digest.receive')
            || mb_strtolower($user->email) !== mb_strtolower($claimed->email)
        ) {
            $claimed->update(['status' => ExecutiveDigestDelivery::STATUS_SKIPPED]);
            $this->refreshRunStatus($claimed->run);

            return;
        }

        try {
            Mail::to($claimed->email)->send(
                new ExecutiveDigestMail(
                    snapshot: $claimed->run->snapshot ?? [],
                    isTest: false,
                ),
            );
            $claimed->update([
                'status' => ExecutiveDigestDelivery::STATUS_SENT,
                'sent_at' => now(),
            ]);
            $this->refreshRunStatus($claimed->run);
        } catch (Throwable $exception) {
            $claimed->update([
                'status' => ExecutiveDigestDelivery::STATUS_FAILED,
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            Log::error('Executive digest delivery failed.', [
                'delivery_id' => $claimed->id,
                'run_id' => $claimed->executive_digest_run_id,
                'exception' => $exception,
            ]);
            $this->refreshRunStatus($claimed->run);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $delivery = ExecutiveDigestDelivery::query()->with('run')->find($this->deliveryId);

        if ($delivery === null || $delivery->status === ExecutiveDigestDelivery::STATUS_SENT) {
            return;
        }

        $delivery->update([
            'status' => ExecutiveDigestDelivery::STATUS_FAILED,
            'last_error' => $exception?->getMessage(),
        ]);
        $this->refreshRunStatus($delivery->run);
    }

    private function refreshRunStatus(ExecutiveDigestRun $run): void
    {
        $statuses = $run->deliveries()->pluck('status');
        $hasPending = $statuses->contains(ExecutiveDigestDelivery::STATUS_QUEUED)
            || $statuses->contains(ExecutiveDigestDelivery::STATUS_SENDING);

        $status = $hasPending
            ? ExecutiveDigestRun::STATUS_READY
            : ($statuses->contains(ExecutiveDigestDelivery::STATUS_FAILED)
                ? ExecutiveDigestRun::STATUS_PARTIAL
                : ExecutiveDigestRun::STATUS_COMPLETED);

        $run->update([
            'status' => $status,
            'finished_at' => $hasPending ? null : now(),
        ]);
    }

    private function claimTimeout(): int
    {
        $connection = (string) config('queue.default');
        $retryAfter = (int) config("queue.connections.{$connection}.retry_after", 90);

        return max(15, $retryAfter - 15);
    }
}
