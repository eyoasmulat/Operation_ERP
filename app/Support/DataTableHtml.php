<?php

namespace App\Support;

use DateTimeInterface;

final class DataTableHtml
{
    private const BADGES = [
        'green' => 'bg-secondary text-secondary-foreground',
        'amber' => 'bg-brand-amber-soft text-brand-amber-ink',
        'red' => 'bg-red-50 text-red-700',
        'slate' => 'bg-muted text-muted-foreground',
        'indigo' => 'bg-secondary text-secondary-foreground',
    ];

    private const BUTTONS = [
        'default' => 'text-muted-foreground hover:bg-secondary hover:text-secondary-foreground',
        'danger' => 'text-red-600 hover:bg-red-50',
        'success' => 'text-primary hover:bg-secondary',
    ];

    public static function badge(string $label, string $tone = 'slate'): string
    {
        return '<span class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap '
            .(self::BADGES[$tone] ?? self::BADGES['slate']).'">'
            .'<span aria-hidden="true" class="size-1.5 rounded-full bg-current"></span>'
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

    /**
     * A single "..." button. The React page listens for data-action="row-menu" and opens a menu next to it,
     * so each row shows one tidy control instead of a row of text links.
     *
     * @param  array<string, scalar|null>  $data  becomes data-* attributes (read in React as dataset keys, e.g. can-edit -> canEdit)
     */
    public static function rowMenu(array $data = []): string
    {
        $attributes = '';

        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<div class="inline-flex justify-end"><button type="button" data-action="row-menu"'.$attributes
            .' aria-label="Row actions" class="inline-grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>'
            .'</button></div>';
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

        return '<time data-local-time datetime="'.e($moment->format(DATE_ATOM)).'" class="text-muted-foreground">'.e($moment->format('H:i')).'</time>';
    }

    public static function duration(?int $minutes): string
    {
        return $minutes === null ? '-' : intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    private static function buttonClasses(string $tone): string
    {
        return 'rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors '.(self::BUTTONS[$tone] ?? self::BUTTONS['default']);
    }
}
