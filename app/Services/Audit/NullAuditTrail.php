<?php

namespace App\Services\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Placeholder until the central Audit Logs module is built. Intentionally does nothing. */
final class NullAuditTrail implements AuditTrail
{
    public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void
    {
        //
    }
}
