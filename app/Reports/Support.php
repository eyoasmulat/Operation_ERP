<?php

namespace App\Reports;

use App\Models\Status;
use App\Support\StatusTones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Small helpers shared by every report. */
final class Support
{
    /** @var array<string, array<string, string>> */
    private static array $statusLabels = [];

    private static ?bool $usersHaveName = null;

    /** SQL-quote a value that is built by the application (dates, configured status keys). */
    public static function q(mixed $value): string
    {
        return DB::connection()->getPdo()->quote((string) $value);
    }

    /** @param list<string> $values */
    public static function in(array $values): string
    {
        return $values === [] ? "''" : implode(',', array_map(fn ($v) => self::q($v), $values));
    }

    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    public static function cfgList(string $key, array $default): array
    {
        return array_values(array_map('strval', (array) (config($key) ?: $default)));
    }

    /** @return list<string> */
    public static function taskClosed(): array
    {
        $db = Status::closedKeys('task');

        return ! empty($db) ? $db : self::cfgList('tasks.statuses.closed', ['completed', 'cancelled']);
    }

    /** @return list<string> */
    public static function taskBlocked(): array
    {
        $db = Status::blockedKeys('task');

        return ! empty($db) ? $db : ['blocked'];
    }

    /** @return list<string> */
    public static function ticketClosed(): array
    {
        $closed = Status::closedKeys('ticket');
        $resolved = Status::resolvedKeys('ticket');
        $all = array_values(array_unique(array_merge($closed, $resolved)));

        return ! empty($all) ? $all : self::cfgList('reports.ticket.closed', ['resolved', 'closed', 'cancelled']);
    }

    /** @return list<string> */
    public static function projectClosed(): array
    {
        $db = Status::closedKeys('project');

        return ! empty($db) ? $db : self::cfgList('projects.statuses.closed', ['completed', 'cancelled']);
    }

    /** @return list<string> */
    public static function meetingClosed(): array
    {
        $db = Status::closedKeys('meeting');

        return ! empty($db) ? $db : self::cfgList('meetings.statuses.closed', ['completed', 'cancelled']);
    }

    /** @return list<string> */
    public static function documentClosed(): array
    {
        $db = Status::closedKeys('document');

        return ! empty($db) ? $db : self::cfgList('documents.statuses.closed', ['approved', 'rejected']);
    }

    /** @return list<string> */
    public static function highSeverity(): array
    {
        return self::cfgList('reports.ticket.high_severity', ['high', 'critical']);
    }

    /** @return list<string> */
    public static function commitmentDelivered(): array
    {
        return self::cfgList('reports.commitment.delivered', ['approved', 'completed', 'accepted']);
    }

    /** @return list<string> */
    public static function commitmentMissed(): array
    {
        return self::cfgList('reports.commitment.missed', ['missed']);
    }

    /** @return list<string> */
    public static function commitmentCarried(): array
    {
        return self::cfgList('reports.commitment.carried', ['carried_over', 'carried']);
    }

    /** @return list<string> Delivered, missed, or no longer expected. */
    public static function commitmentClosed(): array
    {
        return array_values(array_unique([
            ...self::commitmentDelivered(),
            ...self::commitmentMissed(),
            ...self::cfgList('reports.commitment.inactive', ['cancelled']),
        ]));
    }

    /** @return list<string> */
    public static function actionClosed(): array
    {
        return self::cfgList('reports.meeting_action.closed', ['done', 'completed', 'closed', 'cancelled']);
    }

    /** @return list<string> */
    public static function milestoneClosed(): array
    {
        return self::cfgList('reports.milestone.closed', ['completed', 'cancelled']);
    }

    /** @return list<string> */
    public static function deliverableDone(): array
    {
        return self::cfgList('reports.deliverable.done', ['delivered', 'accepted']);
    }

    /** @return list<string> */
    public static function riskClosed(): array
    {
        return self::cfgList('reports.risk.closed', ['closed', 'resolved', 'mitigated']);
    }

    /** Whole days from $from to $to (positive when $to is later). Null when either date is missing. */
    public static function days(?string $from, ?string $to): ?int
    {
        if ($from === null || $to === null || $from === '' || $to === '') {
            return null;
        }

        $a = strtotime(substr($from, 0, 10).' 00:00:00 UTC');
        $b = strtotime(substr($to, 0, 10).' 00:00:00 UTC');

        if ($a === false || $b === false) {
            return null;
        }

        return (int) round(($b - $a) / 86400);
    }

    public static function pct(int|float $part, int|float $whole): string
    {
        return $whole > 0 ? round($part / $whole * 100).'%' : '—';
    }

    /** @param list<int|float> $values */
    public static function avg(array $values, int $decimals = 1): string
    {
        if ($values === []) {
            return '—';
        }

        return (string) round(array_sum($values) / count($values), $decimals);
    }

    public static function money(int|float|string|null $value): string
    {
        return number_format((float) $value, 2);
    }

    public static function date(?string $value): string
    {
        return $value === null || $value === '' ? '—' : substr($value, 0, 10);
    }

    public static function time(?string $value): string
    {
        return $value === null || $value === '' ? '—' : substr($value, 11, 5);
    }

    public static function humanize(?string $key): string
    {
        return $key === null || $key === '' ? '—' : Str::headline($key);
    }

    /** @return array{text: string, href: string} */
    public static function link(string $text, string $href): array
    {
        return ['text' => $text, 'href' => $href];
    }

    public static function statusLabel(string $type, ?string $key): string
    {
        if ($key === null || $key === '') {
            return '—';
        }

        if (! isset(self::$statusLabels[$type])) {
            $labels = [];
            try {
                if (Schema::hasTable('statuses')) {
                    $labels = DB::table('statuses')->where('type', $type)->pluck('label', 'key')->all();
                }
                if ($labels === [] && Schema::hasTable('lookups')) {
                    $lookupTypes = [$type, "{$type}_statuses", "{$type}_priorities", "{$type}_types", "{$type}s"];
                    $labels = DB::table('lookups')->whereIn('type', $lookupTypes)->pluck('name', 'code')->all();
                }
            } catch (\Throwable) {
                $labels = [];
            }

            if ($labels === []) {
                $cfg = config("{$type}.statuses") ?? config("crm_{$type}.statuses") ?? config("reports.{$type}.statuses");
                if (is_array($cfg)) {
                    foreach ($cfg as $k => $v) {
                        $labels[(string) (is_string($k) ? $k : $v)] = (string) (is_string($k) ? $v : Str::headline($v));
                    }
                }
            }

            self::$statusLabels[$type] = $labels;
        }

        return self::$statusLabels[$type][$key] ?? Str::headline($key);
    }

    public static function statusTone(string $type, ?string $key): string
    {
        if ($key === null || $key === '') {
            return 'neutral';
        }

        $color = StatusTones::for($type, $key);

        return match ($color) {
            'emerald', 'green' => 'good',
            'rose', 'red' => 'bad',
            'amber', 'yellow', 'orange' => 'warn',
            default => 'neutral',
        };
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @return array<int, string>
     */
    public static function userNames(iterable $ids): array
    {
        $list = [];

        foreach ($ids as $id) {
            if ($id !== null && $id !== '') {
                $list[(int) $id] = (int) $id;
            }
        }

        $list = array_values($list);

        if ($list === []) {
            return [];
        }

        $names = DB::table('employee_profiles')
            ->whereIn('user_id', $list)
            ->whereNull('deleted_at')
            ->pluck('full_name', 'user_id')
            ->all();

        $missing = array_values(array_diff($list, array_map('intval', array_keys($names))));

        if ($missing !== []) {
            self::$usersHaveName ??= Schema::hasColumn('users', 'name');

            if (self::$usersHaveName) {
                $names += DB::table('users')->whereIn('id', $missing)->pluck('name', 'id')->all();
            }
        }

        $result = [];

        foreach ($list as $id) {
            $result[$id] = (string) ($names[$id] ?? 'User #'.$id);
        }

        return $result;
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @return array<int, string>
     */
    public static function unitNames(iterable $ids): array
    {
        $list = [];

        foreach ($ids as $id) {
            if ($id !== null && $id !== '') {
                $list[(int) $id] = (int) $id;
            }
        }

        if ($list === []) {
            return [];
        }

        return DB::table('organizational_units')
            ->whereIn('id', array_values($list))
            ->pluck('name', 'id')
            ->map(fn ($name) => (string) $name)
            ->all();
    }
}
