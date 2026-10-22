<?php

namespace App\Support;

use DateTimeInterface;

final class DataTableHtml
{
    private const BADGES = [
        'green' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'amber' => 'bg-amber-50 text-amber-700 ring-amber-200',
        'red' => 'bg-red-50 text-red-700 ring-red-200',
        'slate' => 'bg-slate-100 text-slate-600 ring-slate-200',
        'indigo' => 'bg-indigo-50 text-indigo-700 ring-indigo-200',
    ];

    private const BUTTONS = [
        'default' => 'text-slate-600 hover:bg-slate-100',
        'danger' => 'text-red-600 hover:bg-red-50',
        'success' => 'text-brand-teal hover:bg-brand-teal-soft',
    ];

    public static function badge(string $label, string $tone = 'slate'): string
    {
        return '<span class="rounded-full px-2 py-0.5 text-xs font-medium ring-1 '.(self::BADGES[$tone] ?? self::BADGES['slate']).'">'
            .e($label).'</span>';
    }

    public static function link(string $url, string $label, string $tone = 'default'): string
    {
        return '<a data-inertia-link href="'.e($url).'" class="'.self::buttonClasses($tone).'">'.e($label).'</a>';
    }

    public static function post(string $url, string $label, string $tone = 'default'): string
    {
        return '<button type="button" data-inertia-post="'.e($url).'" class="'.self::buttonClasses($tone).'">'.e($label).'</button>';
    }

    /** @param array<string, scalar|null> $data becomes data-* attributes on the button */
    public static function action(string $action, string $label, array $data = [], string $tone = 'default'): string
    {
        $attributes = '';

        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<button type="button" data-action="'.e($action).'"'.$attributes.' class="'.self::buttonClasses($tone).'">'.e($label).'</button>';
    }

    /** @param list<string> $buttons already-built HTML from the methods above */
    public static function actions(array $buttons): string
    {
        return '<div class="inline-flex items-center justify-end gap-1">'.implode('', $buttons).'</div>';
    }

    /**
     * A clock time shown in the VIEWER's own timezone (the browser rewrites it after each draw, exactly like
     * the old React table did). The text here is only the fallback until then.
     */
    public static function localTime(DateTimeInterface|string|null $at): string
    {
        if ($at === null || $at === '') {
            return '-';
        }

        $moment = $at instanceof DateTimeInterface ? $at : new \DateTimeImmutable($at);

        return '<time data-local-time datetime="'.e($moment->format(DATE_ATOM)).'" class="text-slate-600">'.e($moment->format('H:i')).'</time>';
    }

    public static function duration(?int $minutes): string
    {
        return $minutes === null ? '-' : intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    private static function buttonClasses(string $tone): string
    {
        return 'rounded-lg px-2.5 py-1 text-xs font-medium transition '.(self::BUTTONS[$tone] ?? self::BUTTONS['default']);
    }
}
