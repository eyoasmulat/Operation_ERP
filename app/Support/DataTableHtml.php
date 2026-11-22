<?php

namespace App\Support;

use DateTimeInterface;

final class DataTableHtml
{
    private const BADGES = [
        'green' => 'bg-emerald-50 text-emerald-700',
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-brand-amber-soft text-brand-amber-ink',
        'orange' => 'bg-orange-50 text-orange-700',
        'red' => 'bg-red-50 text-red-700',
        'rose' => 'bg-rose-50 text-rose-700',
        'slate' => 'bg-muted text-muted-foreground',
        'indigo' => 'bg-indigo-50 text-indigo-700',
        'blue' => 'bg-blue-50 text-blue-700',
        'purple' => 'bg-purple-50 text-purple-700',
        'violet' => 'bg-violet-50 text-violet-700',
        'cyan' => 'bg-cyan-50 text-cyan-700',
        'teal' => 'bg-teal-50 text-teal-700',
    ];

    private const BUTTONS = [
        'default' => 'text-muted-foreground hover:bg-secondary hover:text-secondary-foreground',
        'danger' => 'text-red-600 hover:bg-red-50',
        'success' => 'text-primary hover:bg-secondary',
        'link' => 'text-sm font-semibold text-primary hover:underline',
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

    /**
     * @param  array<string, scalar|null>  $data
     */
    public static function action(string $action, string $label, array $data = [], string $tone = 'default'): string
    {
        $attributes = '';

        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<button type="button" data-action="'.e($action).'"'.$attributes
            .' class="'.self::buttonClasses($tone).'">'.e($label).'</button>';
    }

    /**
     * Existing three-dot row menu, retained for other modules.
     *
     * @param  array<string, scalar|null>  $data
     */
    public static function rowMenu(array $data = []): string
    {
        $attributes = '';

        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<div class="inline-flex justify-end"><button type="button" data-action="row-menu"'.$attributes
            .' aria-label="Row actions" title="Row actions" class="inline-grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>'
            .'</button></div>';
    }

    public static function dateTile(DateTimeInterface $date): string
    {
        return '<div class="inline-flex w-12 flex-col overflow-hidden rounded-lg border border-border bg-card text-center" title="'.e($date->format('j F Y')).'">'
            .'<span class="bg-secondary py-0.5 text-[10px] font-bold tracking-wide text-primary uppercase">'.e($date->format('M')).'</span>'
            .'<span class="pt-1 text-base leading-none font-bold text-foreground">'.e($date->format('j')).'</span>'
            .'<span class="pb-1 text-[10px] text-muted-foreground">'.e($date->format('D')).'</span></div>';
    }

    public static function monthDayTile(DateTimeInterface $date): string
    {
        return '<div class="inline-flex w-11 flex-col items-center rounded-lg border border-border bg-card px-1 py-1 text-center leading-none" title="'.e($date->format('j F Y')).'">'
            .'<span class="text-[10px] font-bold tracking-wide text-primary uppercase">'.e($date->format('M')).'</span>'
            .'<span class="mt-0.5 text-base font-bold text-primary">'.e($date->format('j')).'</span></div>';
    }

    /**
     * @param  array<string, scalar|null>  $data
     */
    public static function trashAction(string $action, string $label, array $data = []): string
    {
        $attributes = '';

        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<div class="inline-flex justify-end"><button type="button" data-action="'.e($action).'"'.$attributes
            .' aria-label="'.e($label).'" title="'.e($label).'"'
            .' class="inline-grid size-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-red-50 hover:text-red-600">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>'
            .'</button></div>';
    }

    public static function linkButton(string $url, string $label): string
    {
        return '<a data-inertia-link href="'.e($url).'" class="inline-flex h-8 items-center rounded-lg border border-input bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-secondary hover:text-secondary-foreground">'.e($label).'</a>';
    }

    public static function eyeLink(string $url, string $label = 'View'): string
    {
        return '<a data-inertia-link href="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>'
            .'</a>';
    }

    /** An icon-only link with a key icon for access management. */
    public static function keyLink(string $url, string $label = 'Manage access'): string
    {
        return '<a data-inertia-link href="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-[#0057C6] shadow-xs transition-colors hover:bg-[#E8F1FF] hover:border-[#C8DCF8]">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 2.3 2.3a1 1 0 0 0 1.4 0l2.1-2.1a1 1 0 0 0 0-1.4L19 4"/></svg>'
            .'</a>';
    }

    /** An icon-only post button with an action/icon. */
    public static function iconPost(string $url, string $svgIcon, string $label, string $colorClass = 'text-muted-foreground hover:bg-secondary hover:text-primary'): string
    {
        return '<button type="button" data-inertia-post="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card shadow-xs transition-colors '.$colorClass.'">'
            .$svgIcon
            .'</button>';
    }

    /** An icon-only link button with custom SVG icon. */
    public static function iconLink(string $url, string $svgIcon, string $label, string $colorClass = 'text-muted-foreground hover:bg-secondary hover:text-primary'): string
    {
        return '<a data-inertia-link href="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card shadow-xs transition-colors '.$colorClass.'">'
            .$svgIcon
            .'</a>';
    }

    /** An icon-only link with a checklist icon. */
    public static function checklistLink(string $url, string $label = 'Checklist'): string
    {
        return '<a data-inertia-link href="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="m9 12 2 2 4-4"/></svg>'
            .'</a>';
    }

    /** An icon-only link with an edit/pencil icon. */
    public static function editLink(string $url, string $label = 'Edit'): string
    {
        return '<a data-inertia-link href="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>'
            .'</a>';
    }

    /** An icon-only link with a download icon. */
    public static function downloadLink(string $url, string $label = 'Download'): string
    {
        return '<a href="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>'
            .'</a>';
    }

    /**
     * An icon-only button triggering data-action with an intuitive icon.
     *
     * @param  array<string, scalar|null>  $data
     */
    public static function iconAction(string $action, string $iconSvg, string $label, array $data = [], string $tone = 'default'): string
    {
        $attributes = '';

        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        $colorClass = match ($tone) {
            'danger' => 'text-red-600 hover:bg-red-50 hover:text-red-700 hover:border-red-200',
            'success' => 'text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200',
            'primary' => 'text-[#0057C6] hover:bg-[#E8F1FF] hover:text-[#0057C6] hover:border-[#C8DCF8]',
            default => 'text-muted-foreground hover:bg-secondary hover:text-primary',
        };

        return '<button type="button" data-action="'.e($action).'"'.$attributes
            .' aria-label="'.e($label).'" title="'.e($label).'"'
            .' class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card shadow-xs transition-colors '.$colorClass.'">'
            .$iconSvg
            .'</button>';
    }

    /**
     * Organization Unit row actions.
     *
     * @param  array<string, scalar|null>  $data
     */
    public static function unitActions(
        array $data = [],
        bool $canEdit = true,
        bool $canToggle = true,
        bool $isActive = true
    ): string {
        // Pass permissions and status to the React delegated click handler.
        $data = array_merge($data, [
            'canEdit' => $canEdit ? '1' : '0',
            'canToggle' => $canToggle ? '1' : '0',
            'isActive' => $isActive ? '1' : '0',
        ]);

        $buttons = [];

        $viewIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3h7v7"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>';

        $buttons[] = self::iconAction(
            'unit-view',
            $viewIcon,
            'View details',
            $data
        );

        if ($canEdit) {
            $editIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 4 4 4"/><path d="M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z"/></svg>';

            $buttons[] = self::iconAction(
                'unit-edit',
                $editIcon,
                'Quick edit',
                $data
            );
        }

        if ($canToggle) {
            if ($isActive) {
                $deactivateIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.36 6.64A9 9 0 0 1 20.77 15"/><path d="M6.16 6.16a9 9 0 1 0 12.68 12.68"/><path d="M12 2v4"/><path d="m2 2 20 20"/></svg>';

                $buttons[] = self::iconAction(
                    'unit-deactivate',
                    $deactivateIcon,
                    'Deactivate',
                    $data,
                    'danger'
                );
            } else {
                $reactivateIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>';

                $buttons[] = self::iconAction(
                    'unit-reactivate',
                    $reactivateIcon,
                    'Reactivate',
                    $data,
                    'success'
                );
            }
        }

        return self::actions($buttons);
    }

    /** An icon-only button that triggers a data-action with an edit/pencil icon. */
    public static function editAction(string $action, string $label = 'Edit', array $data = []): string
    {
        $attributes = '';
        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<button type="button" data-action="'.e($action).'"'.$attributes.' aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>'
            .'</button>';
    }

    /** An icon-only button that triggers a data-action with an assign/user icon. */
    public static function assignAction(string $action, string $label = 'Assign', array $data = []): string
    {
        $attributes = '';
        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<button type="button" data-action="'.e($action).'"'.$attributes.' aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/></svg>'
            .'</button>';
    }

    /** An icon-only button that triggers a data-action with a preview/eye icon. */
    public static function previewAction(string $action, string $label = 'Preview', array $data = []): string
    {
        $attributes = '';
        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<button type="button" data-action="'.e($action).'"'.$attributes.' aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-secondary hover:text-primary">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>'
            .'</button>';
    }

    /** An icon-only button that triggers a data-action with an archive/deactivate box icon. */
    public static function archiveAction(string $action, string $label = 'Deactivate', array $data = []): string
    {
        $attributes = '';
        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<button type="button" data-action="'.e($action).'"'.$attributes.' aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-rose-50 hover:text-rose-600">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg>'
            .'</button>';
    }

    /** An icon-only button that triggers a data-action with a restore/reactivate reload icon. */
    public static function restoreAction(string $action, string $label = 'Reactivate', array $data = []): string
    {
        $attributes = '';
        foreach ($data as $key => $value) {
            $attributes .= ' data-'.e((string) $key).'="'.e((string) $value).'"';
        }

        return '<button type="button" data-action="'.e($action).'"'.$attributes.' aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-emerald-50 hover:text-emerald-600">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M3 21v-5h5"/></svg>'
            .'</button>';
    }

    public static function duplicateAction(array $data = [], string $label = 'Duplicate role'): string
    {
        $svg = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 0.9 2 2"/></svg>';

        return self::iconAction('duplicate', $svg, $label, $data, 'default');
    }

    public static function activateAction(array $data = [], string $label = 'Activate role'): string
    {
        $svg = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>';

        return self::iconAction('activate', $svg, $label, $data, 'success');
    }

    public static function deactivateAction(array $data = [], string $label = 'Deactivate'): string
    {
        $svg = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.36 6.64A9 9 0 0 1 20.77 15"/><path d="M6.16 6.16a9 9 0 1 0 12.68 12.68"/><path d="M12 2v4"/><path d="m2 2 20 20"/></svg>';

        return self::iconAction('deactivate', $svg, $label, $data, 'danger');
    }

    public static function sendAction(array $data = [], string $label = 'Resend invitation'): string
    {
        $svg = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>';

        return self::iconAction('resend', $svg, $label, $data, 'primary');
    }

    public static function reactivateAction(array $data = [], string $label = 'Reactivate account'): string
    {
        $svg = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>';

        return self::iconAction('reactivate', $svg, $label, $data, 'success');
    }

    /** An icon-only post button with a toggle/power or check icon. */
    public static function togglePost(string $url, bool $isActive, string $label = 'Toggle Status'): string
    {
        $colorClass = $isActive
            ? 'text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700'
            : 'text-muted-foreground hover:bg-secondary hover:text-foreground';

        return '<button type="button" data-inertia-post="'.e($url).'" aria-label="'.e($label).'" title="'.e($label).'" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card shadow-xs transition-colors '.$colorClass.'">'
            .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>'
            .'</button>';
    }

    /** Avatar with initials, a name and an optional small second line (used for employee cells). */
    public static function person(string $name, ?string $subline = null, bool $mono = true): string
    {
        $parts = array_slice(array_values(array_filter(preg_split('/\s+/', trim($name)) ?: [])), 0, 2);

        $initials = implode('', array_map(
            fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)),
            $parts
        ));

        return '<div class="flex items-center gap-3">'
            .'<span class="grid size-9 shrink-0 place-items-center rounded-full bg-secondary text-xs font-bold text-primary">'.e($initials).'</span>'
            .'<span class="min-w-0"><span class="block truncate font-semibold text-foreground">'.e($name).'</span>'
            .($subline !== null && $subline !== ''
                ? '<span class="block truncate text-xs text-muted-foreground'.($mono ? ' font-mono' : '').'">'.e($subline).'</span>'
                : '')
            .'</span></div>';
    }

    public static function personLink(string $url, string $name, ?string $subline = null, bool $mono = false): string
    {
        return '<a data-inertia-link href="'.e($url).'" class="block hover:opacity-80">'.self::person($name, $subline, $mono).'</a>';
    }

    public static function shortDate(?DateTimeInterface $date): string
    {
        return $date === null ? '—' : $date->format('j M Y');
    }

    /**
     * @param  list<string>  $buttons
     */
    public static function actions(array $buttons): string
    {
        return '<div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">'.implode('', $buttons).'</div>';
    }

    public static function localTime(DateTimeInterface|string|null $at): string
    {
        if ($at === null || $at === '') {
            return '-';
        }

        $moment = $at instanceof DateTimeInterface ? $at : new \DateTimeImmutable($at);

        return '<time data-local-time datetime="'.e($moment->format(DATE_ATOM)).'" class="text-foreground">'.e($moment->format('H:i')).'</time>';
    }

    public static function duration(?int $minutes): string
    {
        return $minutes === null
            ? '-'
            : intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    public static function chip(string $label): string
    {
        return '<span class="inline-flex h-7 items-center rounded-md bg-muted px-2.5 text-xs font-semibold whitespace-nowrap text-[#33466b]">'.e($label).'</span>';
    }

    /**
     * @param  list<string>  $buttons
     */
    public static function dotted(array $buttons): string
    {
        return '<div class="inline-flex items-center justify-end gap-1.5">'
            .implode('<span aria-hidden="true" class="text-muted-foreground">&middot;</span>', $buttons)
            .'</div>';
    }

    public static function localDateTime(
        DateTimeInterface|string|null $at,
        string $class = 'text-muted-foreground'
    ): string {
        if ($at === null || $at === '') {
            return '-';
        }

        $moment = $at instanceof DateTimeInterface ? $at : new \DateTimeImmutable($at);

        return '<time data-local-datetime datetime="'.e($moment->format(DATE_ATOM))
            .'" class="'.e($class).'">'
            .e($moment->format('j M Y, H:i')).'</time>';
    }

    private static function buttonClasses(string $tone): string
    {
        $base = $tone === 'link'
            ? ''
            : 'rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors ';

        return $base.(self::BUTTONS[$tone] ?? self::BUTTONS['default']);
    }
}
