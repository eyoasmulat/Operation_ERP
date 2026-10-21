<?php

namespace App\Console\Commands;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Models\Activity;
use Illuminate\Console\Command;

class DispatchCrmFollowUpsCommand extends Command
{
    protected $signature = 'crm:dispatch-follow-ups';

    protected $description = 'No-op reminder scan: existing follow-ups are created idempotently at trigger time.';

    public function handle(): int
    {
        $open = Activity::query()
            ->where('type', ActivityType::FollowUp)
            ->where('status', ActivityStatus::Open)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now())
            ->count();

        $this->info("Open due follow-ups: {$open}. New rows are not created by this command.");

        return self::SUCCESS;
    }
}
