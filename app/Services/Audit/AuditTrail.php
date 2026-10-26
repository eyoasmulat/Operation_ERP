<?php

namespace App\Services\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

interface AuditTrail
{
    /**
     * @param  string  $action  Dotted name, for example "attendance.correction_approved".
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void;
}
