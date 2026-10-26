<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Audit\AuditLogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditSummaryController extends Controller
{
    public function __construct(private readonly AuditLogQuery $audit) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $since = now()->subDay();

        $seal = null;

        if ($user->can('audit_logs.verify')) {
            $last = DB::table('audit_seals')->orderByDesc('period_date')->first();
            $lastCheck = DB::table('activity_log')->whereIn('event', ['audit.verified', 'audit.verification_failed'])->latest('id')->first(['event', 'created_at']);

            $seal = [
                'last_sealed_day' => $last?->period_date,
                'last_check' => $lastCheck?->event === 'audit.verified' ? 'ok' : ($lastCheck === null ? 'never' : 'failed'),
                'last_check_at' => $lastCheck?->created_at,
            ];
        }

        return response()->json([
            'critical' => $this->audit->list($user, ['severity' => 'critical'])->limit(5)->get()
                ->map(fn (AuditLog $log) => $this->audit->present($log, $user))->all(),
            'failed_logins_24h' => $this->audit->list($user, ['action' => 'auth.login_failed'])->reorder()->where('created_at', '>=', $since)->count(),
            'seal' => $seal,
        ]);
    }
}
