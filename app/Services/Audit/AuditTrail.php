<?php

namespace App\Services\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The integration point for the central Audit Logs module.
 *
 * Attendance (and later modules) report important changes here instead of building their own audit
 * store. Until the central module exists the bound implementation does nothing; the module only has to
 * bind its own implementation of this interface. Attendance keeps its own per-record evidence
 * (attendance_adjustments, attendance_correction_requests) either way.
 */
interface AuditTrail
{
    /**
     * @param  string  $action  Dotted name, for example "attendance.correction_approved".
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void;
}
