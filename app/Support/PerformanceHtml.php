<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Cell markup for the Performance tables (reviews, cycles, goals, team...), drawn like the Figma frames:
 * stage pills, "Jul – Dec 2026" periods, short due dates and inline progress bars.
 * Everything that comes from the database is escaped here; the output goes into rawColumns.
 */
final class PerformanceHtml
{
    /** @var array<string, array{0: string, 1: string}> label + badge tone per review status */
    private const REVIEW_STATUS = [
        'draft' => ['Draft', 'slate'],
        'self_assessment' => ['Self-assessment', 'amber'],
        'manager_assessment' => ['Manager assessment', 'indigo'],
        'pending_approval' => ['Approval', 'purple'],
        'returned' => ['Returned', 'amber'],
        'approved' => ['Approved', 'purple'],
        'released' => ['Released', 'green'],
        'cancelled' => ['Cancelled', 'slate'],
        'in_progress' => ['In progress', 'indigo'],
        'completed' => ['Completed', 'green'],
    ];

    /** The stage pill. An open review whose stage is late shows the red "Overdue" pill, as in the design. */
    public static function reviewStatus(string $status, bool $overdue = false): string
    {
        if ($overdue) {
            return DataTableHtml::badge('Overdue', 'red');
        }

        [$label, $tone] = self::REVIEW_STATUS[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'slate'];

        return DataTableHtml::badge($label, $tone);
    }

    /** "Jul – Dec 2026", "Jul 2025 – Dec 2026" or "Jul 2026" depending on what the two dates share. */
    public static function period(DateTimeInterface|string|null $start, DateTimeInterface|string|null $end): string
    {
        $from = self::date($start);
        $to = self::date($end);

        if ($from === null || $to === null) {
            return '—';
        }

        if ($from->format('Y-m') === $to->format('Y-m')) {
            return e($from->format('M Y'));
        }

        return e($from->format('Y') === $to->format('Y')
            ? $from->format('M').' – '.$to->format('M Y')
            : $from->format('M Y').' – '.$to->format('M Y'));
    }

    /** "12 Nov"; the year is added only when it is not the current one. */
    public static function shortDate(DateTimeInterface|string|null $date): string
    {
        $moment = self::date($date);

        if ($moment === null) {
            return '—';
        }

        return e($moment->format($moment->format('Y') === date('Y') ? 'j M' : 'j M Y'));
    }

    /** A thin bar with the percentage in bold, e.g. the Progress column of cycles and goals. */
    public static function progress(int|float|null $percent): string
    {
        if ($percent === null) {
            return '<span class="text-muted-foreground">—</span>';
        }

        $value = max(0, min(100, (int) round($percent)));

        return '<div class="flex items-center gap-3"><div class="h-2 w-28 shrink-0 overflow-hidden rounded-full bg-secondary" role="progressbar" aria-valuenow="'.$value.'" aria-valuemin="0" aria-valuemax="100">'
            .'<div class="h-full rounded-full bg-primary" style="width:'.$value.'%"></div></div>'
            .'<span class="w-10 text-sm font-bold text-foreground">'.$value.'%</span></div>';
    }

    /** A bold title with a muted second line (goal title + due date, plan, etc.). */
    public static function titled(string $title, ?string $subline = null, string $titleClass = 'font-bold text-foreground'): string
    {
        return '<span class="block '.e($titleClass).'">'.e($title).'</span>'
            .($subline !== null && $subline !== '' ? '<span class="block text-xs text-muted-foreground">'.e($subline).'</span>' : '');
    }

    /** An employee avatar cell that links to a page without a full reload. */
    public static function personLink(string $url, string $name, ?string $subline = null): string
    {
        return '<a data-inertia-link href="'.e($url).'" class="block hover:opacity-80">'.DataTableHtml::person($name, $subline).'</a>';
    }

    private static function date(DateTimeInterface|string|null $value): ?DateTimeInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof DateTimeInterface ? $value : new DateTimeImmutable($value);
    }
}
