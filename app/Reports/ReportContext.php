<?php

namespace App\Reports;

use App\Models\OrganizationalUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/** Everything a report needs to know about who runs it and with which filters. */
final class ReportContext
{
    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'this_week' => 'This week',
        'last_week' => 'Last week',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'last_30_days' => 'Last 30 days',
        'next_30_days' => 'Next 30 days',
        'this_quarter' => 'This quarter',
        'this_year' => 'This year',
        'all' => 'All dates',
        'custom' => 'Custom range',
    ];

    /**
     * @param  list<int>|null  $unitIds  the chosen unit and everything below it
     */
    public function __construct(
        public readonly User $user,
        public readonly CarbonImmutable $today,
        public readonly string $preset,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
        public readonly ?int $unitId,
        public readonly ?array $unitIds,
        public readonly ?int $projectId,
        public readonly ?int $userId,
        public readonly int $limit,
    ) {}

    /** @param  array<string, mixed>  $input */
    public static function make(User $user, Report $report, array $input, int $limit): self
    {
        $today = CarbonImmutable::parse(now()->toDateString());
        $filters = $report->filters();
        $preset = $report->defaultPreset();
        $from = null;
        $to = null;

        if (in_array('date', $filters, true)) {
            $from = $to = self::parseDate($input['date'] ?? null) ?? $today;
            $preset = 'custom';
        } elseif (in_array('period', $filters, true)) {
            $candidate = (string) ($input['preset'] ?? $preset);
            $preset = array_key_exists($candidate, self::PRESETS) ? $candidate : $preset;

            if ($preset === 'custom') {
                [$defaultFrom, $defaultTo] = self::range($report->defaultPreset() === 'custom' ? 'this_month' : $report->defaultPreset(), $today);
                $from = self::parseDate($input['from'] ?? null) ?? $defaultFrom;
                $to = self::parseDate($input['to'] ?? null) ?? $defaultTo;

                if ($from !== null && $to !== null && $from->greaterThan($to)) {
                    [$from, $to] = [$to, $from];
                }
            } else {
                [$from, $to] = self::range($preset, $today);
            }
        }

        $unitId = in_array('unit', $filters, true) ? self::parseId($input['unit_id'] ?? null) : null;
        $unitIds = $unitId === null ? null : array_values(array_map('intval', OrganizationalUnit::expandWithDescendants([$unitId])));

        return new self(
            user: $user,
            today: $today,
            preset: $preset,
            from: $from,
            to: $to,
            unitId: $unitId,
            unitIds: $unitIds,
            projectId: in_array('project', $filters, true) ? self::parseId($input['project_id'] ?? null) : null,
            userId: in_array('user', $filters, true) ? self::parseId($input['user_id'] ?? null) : null,
            limit: $limit,
        );
    }

    /** The same context without unit / project / person filters (used to fill the filter lists). */
    public function neutral(): self
    {
        return new self($this->user, $this->today, $this->preset, $this->from, $this->to, null, null, null, null, $this->limit);
    }

    public function hasPeriod(): bool
    {
        return $this->from !== null && $this->to !== null;
    }

    public function fromDate(): ?string
    {
        return $this->from?->toDateString();
    }

    public function toDate(): ?string
    {
        return $this->to?->toDateString();
    }

    public function fromTs(): ?string
    {
        return $this->from?->format('Y-m-d').' 00:00:00';
    }

    public function toTs(): ?string
    {
        return $this->to?->format('Y-m-d').' 23:59:59';
    }

    public function todayDate(): string
    {
        return $this->today->toDateString();
    }

    /** Number of days in the period, at least 1. */
    public function periodDays(): int
    {
        if (! $this->hasPeriod()) {
            return 1;
        }

        return max(1, (int) round($this->from->diffInDays($this->to, true)) + 1);
    }

    /**
     * The period of the same length directly before this one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function previousPeriod(): ?array
    {
        if (! $this->hasPeriod()) {
            return null;
        }

        $days = $this->periodDays();
        $end = $this->from->subDay();

        return [$end->subDays($days - 1), $end];
    }

    public function periodLabel(): string
    {
        if (! $this->hasPeriod()) {
            return 'All dates';
        }

        return $this->from->equalTo($this->to)
            ? $this->from->format('D j M Y')
            : $this->from->format('j M Y').' – '.$this->to->format('j M Y');
    }

    /** Restrict a date column (or a timestamp column) to the period. */
    public function applyPeriod(Builder $query, string $column, bool $timestamp = false): Builder
    {
        if (! $this->hasPeriod()) {
            return $query;
        }

        return $timestamp
            ? $query->where($column, '>=', $this->fromTs())->where($column, '<=', $this->toTs())
            : $query->where($column, '>=', $this->fromDate())->where($column, '<=', $this->toDate());
    }

    /** @return array<string, mixed> */
    public function toFilterArray(): array
    {
        return [
            'preset' => $this->preset,
            'from' => $this->fromDate(),
            'to' => $this->toDate(),
            'date' => $this->fromDate(),
            'unit_id' => $this->unitId,
            'project_id' => $this->projectId,
            'user_id' => $this->userId,
        ];
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} */
    public static function range(string $preset, CarbonImmutable $t): array
    {
        return match ($preset) {
            'today' => [$t, $t],
            'yesterday' => [$t->subDay(), $t->subDay()],
            'this_week' => [$t->startOfWeek(CarbonInterface::MONDAY), $t->endOfWeek(CarbonInterface::SUNDAY)->startOfDay()],
            'last_week' => [
                $t->subWeek()->startOfWeek(CarbonInterface::MONDAY),
                $t->subWeek()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay(),
            ],
            'last_month' => [
                $t->subMonthNoOverflow()->startOfMonth(),
                $t->subMonthNoOverflow()->endOfMonth()->startOfDay(),
            ],
            'last_30_days' => [$t->subDays(29), $t],
            'next_30_days' => [$t, $t->addDays(29)],
            'this_quarter' => [$t->startOfQuarter(), $t->endOfQuarter()->startOfDay()],
            'this_year' => [$t->startOfYear(), $t->endOfYear()->startOfDay()],
            'all' => [null, null],
            default => [$t->startOfMonth(), $t->endOfMonth()->startOfDay()],
        };
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)?->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function parseId(mixed $value): ?int
    {
        return is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0 ? (int) $value : null;
    }
}
