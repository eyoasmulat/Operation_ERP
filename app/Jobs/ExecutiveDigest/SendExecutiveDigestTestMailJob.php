<?php

namespace App\Jobs\ExecutiveDigest;

use App\Mail\ExecutiveDigestMail;
use App\Models\ExecutiveDigestSetting;
use App\Models\User;
use App\Services\ExecutiveDigest\ExecutiveDigestSettingsService;
use App\Services\ExecutiveDigest\ExecutiveDigestSnapshotBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class SendExecutiveDigestTestMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  list<string>  $sections
     * @param  array{cost_center_budget_percent: int, escalation_pending_hours: int}  $thresholds
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $email,
        public readonly string $reportDate,
        public readonly array $sections,
        public readonly array $thresholds,
    ) {}

    public function handle(
        ExecutiveDigestSettingsService $settings,
        ExecutiveDigestSnapshotBuilder $snapshots,
    ): void {
        $user = User::query()->whereKey($this->userId)->whereNull('deactivated_at')->first();

        if ($user === null || ! $user->can('system_settings.update') || mb_strtolower($user->email) !== mb_strtolower($this->email)) {
            throw new AuthorizationException('The test digest requester is no longer authorized to receive this email.');
        }

        $setting = new ExecutiveDigestSetting([
            'sections' => $this->sections,
            'thresholds' => $this->thresholds,
        ]);
        $tz = $settings->timezone();
        $nowInTz = CarbonImmutable::now($tz);
        $date = $this->reportDate === $nowInTz->toDateString()
            ? $nowInTz
            : CarbonImmutable::parse($this->reportDate, $tz);
        $snapshot = $snapshots->build($date, $setting);

        Mail::to($this->email)->send(new ExecutiveDigestMail(
            snapshot: $snapshot,
            isTest: true,
        ));
    }
}
