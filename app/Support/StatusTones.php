<?php

namespace App\Support;

final class StatusTones
{
    public static function priority(string $priority): string
    {
        return match ($priority) {
            'critical' => 'red',
            'high' => 'amber',
            default => 'slate',
        };
    }

    public static function task(string $status): string
    {
        return match ($status) {
            'completed' => 'green',
            'in_progress', 'in_review', 'reviewed' => 'indigo',
            'blocked' => 'amber',
            'cancelled', 'rejected' => 'red',
            default => 'slate',
        };
    }

    public static function ticket(string $status): string
    {
        return match ($status) {
            'closed', 'resolved' => 'green',
            'blocked', 'cancelled' => 'red',
            'in_progress', 'reopened' => 'indigo',
            'triaged' => 'amber',
            default => 'slate',
        };
    }

    public static function project(string $status): string
    {
        return match ($status) {
            'active', 'completed' => 'green',
            'at_risk', 'on_hold' => 'amber',
            'cancelled' => 'red',
            'planned' => 'indigo',
            default => 'slate',
        };
    }

    public static function plan(string $status): string
    {
        return match ($status) {
            'closed' => 'green',
            'cancelled' => 'red',
            'active' => 'indigo',
            'pending_approval' => 'amber',
            default => 'slate',
        };
    }

    public static function leave(string $status): string
    {
        return match ($status) {
            'approved' => 'green',
            'pending' => 'amber',
            'rejected' => 'red',
            default => 'slate',
        };
    }

    public static function attendance(string $status): string
    {
        return match ($status) {
            'present', 'remote' => 'green',
            'late', 'half_day' => 'amber',
            'absent' => 'red',
            default => 'slate',
        };
    }

    public static function meeting(string $status): string
    {
        return match ($status) {
            'completed' => 'green',
            'in_progress', 'scheduled' => 'indigo',
            'cancelled' => 'red',
            default => 'slate',
        };
    }

    public static function humanize(string $key): string
    {
        return ucfirst(str_replace('_', ' ', $key));
    }
}
