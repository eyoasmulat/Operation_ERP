<?php

namespace App\Support;

use App\Models\Lookup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StatusTones
{
    /**
     * In-memory cache for tone lookups.
     *
     * @var array<string, array<string, string>>
     */
    private static array $cache = [];

    public static function for(string $domain, string $status): string
    {
        $domain = strtolower($domain);
        $status = strtolower($status);

        // Check in-memory cache first
        if (isset(self::$cache[$domain][$status])) {
            return self::$cache[$domain][$status];
        }

        // 1. If it's a workflow status type in statuses table
        $workflowTypes = ['project', 'task', 'ticket', 'meeting', 'weekly_plan', 'document', 'plan', 'lead', 'crm_lead', 'lead_status'];
        $lookupDomain = match ($domain) {
            'plan' => 'weekly_plan',
            'crm_lead', 'lead_status' => 'lead',
            default => $domain,
        };

        if (in_array($lookupDomain, $workflowTypes, true)) {
            try {
                if (Schema::hasTable('statuses')) {
                    $color = DB::table('statuses')
                        ->where('type', $lookupDomain)
                        ->where('key', $status)
                        ->value('color');

                    if ($color) {
                        return self::$cache[$domain][$status] = self::normalizeColor($color);
                    }
                }
            } catch (\Throwable) {
                // Safe fallback if database isn't connected or migrated
            }
        }

        // 2. Check lookups table
        $lookupTypeMap = [
            'lead' => 'lead_statuses',
            'lead_status' => 'lead_statuses',
            'crm_lead' => 'lead_statuses',
            'customer' => 'customer_account_statuses',
            'customer_status' => 'customer_account_statuses',
            'crm_customer' => 'customer_account_statuses',
            'activity' => 'activity_statuses',
            'activity_status' => 'activity_statuses',
            'activity_type' => 'activity_types',
            'product_type' => 'product_types',
            'campaign_type' => 'campaign_types',
            'campaign_status' => 'campaign_statuses',
            'priority' => 'priorities',
            'attendance' => 'attendance_statuses',
            'commitment' => 'commitment_statuses',
            'risk_category' => 'risk_categories',
            'ticket_kind' => 'ticket_kinds',
            'leave' => 'leave_statuses', // fallback
        ];

        $lookupType = $lookupTypeMap[$domain] ?? $domain;

        try {
            if (Schema::hasTable('lookups')) {
                $color = Lookup::colorMapFor($lookupType)[$status] ?? null;
                if ($color) {
                    return self::$cache[$domain][$status] = self::normalizeColor($color);
                }
            }
        } catch (\Throwable) {
            // Safe fallback
        }

        // 3. Fallback matching
        $fallback = match ($domain) {
            'priority' => match ($status) {
                'critical' => 'rose',
                'high' => 'amber',
                'medium' => 'blue',
                default => 'slate',
            },
            'task' => match ($status) {
                'completed' => 'emerald',
                'in_progress', 'in_review', 'reviewed' => 'indigo',
                'blocked' => 'amber',
                'cancelled', 'rejected' => 'rose',
                default => 'slate',
            },
            'ticket' => match ($status) {
                'closed', 'resolved' => 'emerald',
                'blocked', 'cancelled' => 'rose',
                'in_progress', 'reopened' => 'indigo',
                'triaged', 'waiting_customer' => 'amber',
                default => 'slate',
            },
            'project' => match ($status) {
                'active', 'completed' => 'emerald',
                'at_risk', 'on_hold' => 'amber',
                'cancelled' => 'rose',
                'planned' => 'indigo',
                default => 'slate',
            },
            'plan', 'weekly_plan' => match ($status) {
                'closed' => 'emerald',
                'cancelled' => 'rose',
                'active' => 'indigo',
                'pending_approval' => 'amber',
                default => 'slate',
            },
            'leave' => match ($status) {
                'approved' => 'emerald',
                'pending' => 'amber',
                'rejected' => 'rose',
                default => 'slate',
            },
            'attendance' => match ($status) {
                'present', 'remote' => 'emerald',
                'late', 'half_day' => 'amber',
                'absent' => 'rose',
                default => 'slate',
            },
            'meeting' => match ($status) {
                'completed' => 'emerald',
                'in_progress', 'scheduled' => 'indigo',
                'cancelled' => 'rose',
                default => 'slate',
            },
            'lead', 'lead_status' => match ($status) {
                'new' => 'blue',
                'contacted' => 'amber',
                'qualified' => 'emerald',
                'unqualified' => 'slate',
                'converted' => 'indigo',
                default => 'slate',
            },
            'customer', 'customer_status' => match ($status) {
                'active' => 'emerald',
                default => 'slate',
            },
            'activity', 'activity_status' => match ($status) {
                'completed' => 'emerald',
                'open' => 'blue',
                'cancelled' => 'slate',
                default => 'slate',
            },
            'activity_type' => match ($status) {
                'task' => 'blue',
                'call' => 'emerald',
                'meeting' => 'purple',
                'follow_up' => 'amber',
                default => 'slate',
            },
            default => 'slate',
        };

        return self::$cache[$domain][$status] = self::normalizeColor($fallback);
    }

    public static function priority(string $priority): string
    {
        return self::for('priority', $priority);
    }

    public static function task(string $status): string
    {
        return self::for('task', $status);
    }

    public static function ticket(string $status): string
    {
        return self::for('ticket', $status);
    }

    public static function project(string $status): string
    {
        return self::for('project', $status);
    }

    public static function plan(string $status): string
    {
        return self::for('plan', $status);
    }

    public static function leave(string $status): string
    {
        return self::for('leave', $status);
    }

    public static function attendance(string $status): string
    {
        return self::for('attendance', $status);
    }

    public static function meeting(string $status): string
    {
        return self::for('meeting', $status);
    }

    public static function humanize(string $key): string
    {
        return ucfirst(str_replace('_', ' ', $key));
    }

    public static function hex(string $color): string
    {
        return Lookup::COLOR_PALETTE[self::normalizeColor($color)]['hex'] ?? '#64748B';
    }

    public static function flushCache(): void
    {
        self::$cache = [];
    }

    /**
     * Map of status tones to share with Inertia frontend.
     *
     * @return array<string, array<string, string>>
     */
    public static function sharedMap(): array
    {
        $map = [];

        try {
            if (Schema::hasTable('statuses')) {
                $statusRows = DB::table('statuses')->get(['type', 'key', 'color']);
                foreach ($statusRows as $row) {
                    $map[$row->type][$row->key] = self::normalizeColor($row->color);
                }
            }

            if (Schema::hasTable('lookups')) {
                $lookups = Lookup::query()->where('is_active', true)->get(['type', 'code', 'color']);
                foreach ($lookups as $lookup) {
                    $map[$lookup->type][$lookup->code] = self::normalizeColor($lookup->color);
                }
            }
        } catch (\Throwable) {
            // Return empty or fallback
        }

        return $map;
    }

    private static function normalizeColor(string $color): string
    {
        // Normalize green -> emerald, red -> rose for consistent Tailwind palettes
        return match ($color) {
            'green' => 'emerald',
            'red' => 'rose',
            default => $color,
        };
    }
}
