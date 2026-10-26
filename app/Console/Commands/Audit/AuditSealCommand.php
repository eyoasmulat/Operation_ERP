<?php

namespace App\Console\Commands\Audit;

use App\Services\Audit\ActivityLogAuditTrail;
use App\Services\Audit\AuditSealer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class AuditSealCommand extends Command
{
    protected $signature = 'audit:seal {--date= : Seal up to and including this UTC date (default: yesterday)}';

    protected $description = 'Seal the audit log for every finished UTC day (idempotent)';

    public function handle(AuditSealer $sealer, ActivityLogAuditTrail $trail): int
    {
        $through = $this->option('date') ? Carbon::parse((string) $this->option('date'), 'UTC') : now()->utc()->subDay();

        if ($through->copy()->startOfDay()->gte(now()->utc()->startOfDay())) {
            $this->error('Only finished days can be sealed. Use yesterday or earlier.');

            return self::FAILURE;
        }

        $seals = $sealer->sealThrough($through);

        foreach ($seals as $seal) {
            $trail->write(
                action: 'audit.sealed',
                subjectType: null,
                subjectId: null,
                after: ['period_date' => $seal->period_date, 'row_count' => $seal->row_count, 'seal_hash' => $seal->seal_hash],
                failClosed: false,
            );
            $this->line("Sealed {$seal->period_date}: {$seal->row_count} entries.");
        }

        $this->info($seals === [] ? 'Nothing to seal.' : count($seals).' day(s) sealed.');

        return self::SUCCESS;
    }
}
