<?php

namespace App\Console\Commands\Audit;

use App\Services\Audit\ActivityLogAuditTrail;
use App\Services\Audit\AuditAlerter;
use App\Services\Audit\AuditVerifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditVerifyCommand extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Recompute every audit seal and report the first mismatch (exit code 1 on failure)';

    public function handle(AuditVerifier $verifier, ActivityLogAuditTrail $trail, AuditAlerter $alerts): int
    {
        $problem = $verifier->firstProblem();
        $seals = DB::table('audit_seals')->count();

        if ($problem === null) {
            $trail->write(action: 'audit.verified', subjectType: null, subjectId: null, after: ['seals' => $seals], failClosed: false);
            $this->info("Audit log verified: {$seals} seal(s) intact.");

            return self::SUCCESS;
        }

        $range = $problem['from_id'] === null ? '' : " (ids {$problem['from_id']}–{$problem['to_id']})";
        $this->error("VERIFICATION FAILED on {$problem['day']}{$range}: {$problem['message']}");

        $trail->write(
            action: 'audit.verification_failed',
            subjectType: null,
            subjectId: null,
            after: $problem,
            failClosed: false,
            outcome: 'failed',
        );

        $alerts->raise('seal_failure', $problem['day'], (int) config('audit.alerts.seal_failure.window_minutes', 60),
            'Audit log integrity check failed', "{$problem['message']} Day: {$problem['day']}{$range}.", critical: true);

        return self::FAILURE;
    }
}
