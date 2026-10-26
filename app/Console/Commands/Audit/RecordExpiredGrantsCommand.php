<?php

namespace App\Console\Commands\Audit;

use App\Models\UserPermissionGrant;
use App\Services\Audit\ActivityLogAuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecordExpiredGrantsCommand extends Command
{
    protected $signature = 'audit:record-expired-grants';

    protected $description = 'Write one grant.expired audit entry for every time-limited grant that ran out';

    public function handle(ActivityLogAuditTrail $trail): int
    {
        $morph = (new UserPermissionGrant)->getMorphClass();
        $count = 0;

        UserPermissionGrant::query()
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())->whereNull('revoked_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('activity_log')
                ->where('event', 'grant.expired')->where('subject_type', $morph)
                ->whereColumn('subject_id', 'user_permission_grants.id'))
            ->orderBy('id')
            ->each(function (UserPermissionGrant $grant) use ($trail, &$count): void {
                $trail->write(
                    action: 'grant.expired',
                    subjectType: $grant->getMorphClass(),
                    subjectId: $grant->getKey(),
                    after: ['effect' => $grant->effect, 'user_id' => $grant->user_id, 'permission_id' => $grant->permission_id, 'expired_at' => $grant->expires_at?->toIso8601String()],
                    actor: null,
                    failClosed: false,
                );
                $count++;
            });

        $this->info("{$count} expired grant(s) recorded.");

        return self::SUCCESS;
    }
}
