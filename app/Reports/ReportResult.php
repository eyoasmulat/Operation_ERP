<?php

namespace App\Reports;

use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

/**
 * What a report returns: headline numbers, tables and notes. A cell is a scalar, null, or
 * ['text' => ..., 'href' => ...] for a link. Numeric columns are right-aligned automatically.
 */
final class ReportResult
{
    /** @var list<array{label: string, value: int|float|string, hint: ?string, tone: string, group?: string, comparison?: array{previous: int|float|string, difference: string, percentChange: ?string, direction: string, tone: string}}> */
    private array $cards = [];

    /** @var list<array{title: string, kind: string, valueLabel: ?string, points: list<array{key: string, label: string, value: float}>}> */
    private array $charts = [];

    /** When set, every chart on this report is a horizontal bar chart. */
    private bool $barCharts = false;

    /** When set, tables stay tables and are not also drawn as charts. */
    private bool $sectionCharts = true;

    /** @var list<array<string, mixed>> */
    private array $sections = [];

    /** @var list<string> */
    private array $notes = [];

    public static function make(): self
    {
        return new self;
    }

    /** @param  'neutral'|'good'|'warn'|'bad'  $tone */
    public function card(
        string $label,
        int|float|string $value,
        ?string $hint = null,
        string $tone = 'neutral',
        ?array $comparison = null,
        ?string $group = null,
    ): self {
        $card = ['label' => $label, 'value' => $value, 'hint' => $hint, 'tone' => $tone];

        if ($comparison !== null) {
            $card['comparison'] = $comparison;
        }

        if ($group !== null) {
            $card['group'] = $group;
        }

        $this->cards[] = $card;

        return $this;
    }

    /** Draw this report's charts as horizontal bars. */
    public function barCharts(): self
    {
        $this->barCharts = true;

        return $this;
    }

    /** Keep each table as a table. Do not add a chart for it. */
    public function skipSectionCharts(): self
    {
        $this->sectionCharts = false;

        return $this;
    }

    /**
     * @param  list<array{key?: string, label: string, planned: int|float, delivered: int|float}>  $groups
     * @param  array{0: string, 1: string}  $series  labels for the planned and delivered bars
     */
    public function groupedChart(string $title, array $groups, array $series = ['Planned', 'Delivered']): self
    {
        $built = [];

        foreach (array_values($groups) as $index => $group) {
            $built[] = [
                'key' => (string) ($group['key'] ?? $index),
                'label' => $group['label'],
                'planned' => (float) $group['planned'],
                'delivered' => (float) $group['delivered'],
            ];
        }

        $this->charts[] = [
            'title' => $title,
            'kind' => 'grouped',
            'valueLabel' => null,
            'points' => [],
            'groups' => $built,
            'series' => [$series[0], $series[1]],
        ];

        return $this;
    }

    /**
     * Several counts per row, drawn on one scale. Rows stay in the order given.
     *
     * @param  list<array{key?: string, label: string, values: array<string, int|float>}>  $rows
     * @param  list<array{key: string, label: string, color?: string}>  $series
     */
    public function seriesChart(string $title, array $rows, array $series): self
    {
        $built = [];

        foreach (array_values($rows) as $index => $row) {
            $values = [];

            foreach ($series as $item) {
                $values[$item['key']] = (float) ($row['values'][$item['key']] ?? 0);
            }

            $built[] = [
                'key' => (string) ($row['key'] ?? $index),
                'label' => $row['label'],
                'values' => $values,
            ];
        }

        $this->charts[] = [
            'title' => $title,
            'kind' => 'series',
            'valueLabel' => null,
            'points' => [],
            'groups' => $built,
            'series' => array_map(fn(array $item): array => [
                'key' => $item['key'],
                'label' => $item['label'],
                'color' => $item['color'] ?? null,
            ], $series),
        ];

        return $this;
    }

    /**
     * @param  list<array{key?: string, label: string, value: int|float}>  $points
     */
    public function chart(string $title, array $points, string $kind = 'bar', ?string $valueLabel = null): self
    {
        $built = [];

        foreach (array_values($points) as $index => $point) {
            $built[] = [
                'key' => (string) ($point['key'] ?? $index),
                'label' => $point['label'],
                'value' => (float) $point['value'],
            ];
        }

        $this->charts[] = [
            'title' => $title,
            'kind' => in_array($kind, ['donut', 'column', 'bar'], true) ? $kind : 'bar',
            'valueLabel' => $valueLabel,
            'points' => $built,
        ];

        return $this;
    }

    /**
     * @param  array<string, string>  $columns  key => heading
     * @param  iterable<array<string, mixed>>  $rows
     */
    public function section(
        string $title,
        array $columns,
        iterable $rows,
        ?string $description = null,
        bool $truncated = false,
        ?string $empty = null,
    ): self {
        $rows = is_array($rows) ? array_values($rows) : iterator_to_array($rows, false);

        $this->sections[] = [
            'title' => $title,
            'description' => $description,
            'columns' => $this->describeColumns($columns, $rows),
            'rows' => $rows,
            'truncated' => $truncated,
            'empty' => $empty ?? 'Nothing to show for this selection.',
        ];

        return $this;
    }

    public function note(string $text): self
    {
        $this->notes[] = $text;

        return $this;
    }

    public function hasContent(): bool
    {
        return $this->cards !== [] || $this->charts !== [] || $this->sections !== [];
    }

    /**
     * Page payload. Section rows stay on the server and are loaded through {@see toDataTable()}.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'cards' => $this->cards,
            'charts' => $this->charts(),
            'sections' => array_map(fn(array $section): array => [
                'title' => $section['title'],
                'description' => $section['description'],
                'columns' => $section['columns'],
                'truncated' => $section['truncated'],
                'empty' => $section['empty'],
                'rowCount' => count($section['rows']),
            ], $this->sections),
            'notes' => $this->notes,
        ];
    }

    /** One section, paged and searched the way Yajra DataTables expects. */
    public function toDataTable(int $sectionIndex): JsonResponse
    {
        $section = $this->sections[$sectionIndex] ?? null;

        if ($section === null) {
            return DataTables::of([])->make(true);
        }

        $rows = [];

        foreach ($section['rows'] as $row) {
            $flat = [];

            foreach ($section['columns'] as $column) {
                $key = $column['key'];
                $cell = $row[$key] ?? null;
                $flat[$key] = $this->flatCell($cell);
                $href = is_array($cell) ? (string) ($cell['href'] ?? '') : '';

                if ($this->safeHref($href)) {
                    $flat['_href_' . $key] = $href;
                }
            }

            $rows[] = $flat;
        }

        return DataTables::of($rows)->make(true);
    }

    /**
     * @param  resource  $handle
     * @param  int|null  $sectionIndex
     * @param  array<string, mixed>  $meta
     */
    public function writeCsv($handle, ?int $sectionIndex = null, array $meta = []): void
    {
        // -------------------------------------------------------------------------
        // SINGLE TABLE EXPORT (Clean, pure tabular CSV for a specific section)
        // -------------------------------------------------------------------------
        if ($sectionIndex !== null && isset($this->sections[$sectionIndex])) {
            $section = $this->sections[$sectionIndex];

            $this->put($handle, ['# Report', $meta['title'] ?? 'Enterprise Report']);
            $this->put($handle, ['# Table', $section['title']]);
            if (!empty($meta['period'])) {
                $this->put($handle, ['# Period', $meta['period']]);
            }
            if (!empty($meta['unit'])) {
                $this->put($handle, ['# Department', $meta['unit']]);
            }
            $this->put($handle, ['# Generated', $meta['generated'] ?? now()->format('Y-m-d H:i')]);
            $this->put($handle, []);

            // Column Headers
            $this->put($handle, array_map(fn(array $c) => $c['label'], $section['columns']));

            // Data Rows
            foreach ($section['rows'] as $row) {
                $line = [];

                foreach ($section['columns'] as $column) {
                    $cell = $row[$column['key']] ?? '';
                    $line[] = $this->csvSafe(is_array($cell) ? (string) ($cell['text'] ?? '') : (string) $cell);
                }

                $this->put($handle, $line);
            }

            if ($section['truncated']) {
                $this->put($handle, ['# (More rows exist than the export limit; narrow the filters to see all records)']);
            }

            return;
        }

        // -------------------------------------------------------------------------
        // FULL REPORT EXPORT (Clearly demarcated blocks so tables never collide)
        // -------------------------------------------------------------------------
        if ($this->cards !== []) {
            $this->put($handle, ['# -------------------------------------------------------------']);
            $this->put($handle, ['# 1. EXECUTIVE SUMMARY (KEY PERFORMANCE INDICATORS)']);
            $this->put($handle, ['# -------------------------------------------------------------']);
            $this->put($handle, ['Metric', 'Value', 'Context / Description']);

            foreach ($this->cards as $card) {
                $hint = $card['hint'] ?? '';

                if (isset($card['comparison'])) {
                    $comparison = $card['comparison'];
                    $change = $comparison['percentChange'] ?? 'Unavailable because the previous value was zero';
                    $hint = trim($hint . ' Previous period: ' . $comparison['previous'] . '. Difference: ' . $comparison['difference'] . '. Percentage change: ' . $change . '.');
                }

                $this->put($handle, [$card['label'], $card['value'], $hint]);
            }
            $this->put($handle, []);
        }

        if ($this->charts !== []) {
            $this->put($handle, ['# -------------------------------------------------------------']);
            $this->put($handle, ['# 2. ANALYTICS & DISTRIBUTION SUMMARY']);
            $this->put($handle, ['# -------------------------------------------------------------']);

            foreach ($this->charts as $chart) {
                $this->put($handle, ['# Chart: ' . $chart['title']]);

                if (($chart['kind'] ?? '') === 'series') {
                    $this->put($handle, array_merge(['Category'], array_column($chart['series'], 'label')));

                    foreach ($chart['groups'] as $group) {
                        $line = [$group['label']];

                        foreach ($chart['series'] as $item) {
                            $line[] = $group['values'][$item['key']] ?? 0;
                        }

                        $this->put($handle, $line);
                    }
                } else {
                    $this->put($handle, ['Category', 'Value']);
                    foreach ($chart['points'] as $point) {
                        $this->put($handle, [$point['label'], $point['value']]);
                    }
                }
                $this->put($handle, []);
            }
        }

        $tableNumber = 1;
        foreach ($this->sections as $section) {
            $this->put($handle, ['# -------------------------------------------------------------']);
            $this->put($handle, ['# 3.' . $tableNumber . ' TABLE: ' . $section['title']]);
            if ($section['description']) {
                $this->put($handle, ['# Description: ' . $section['description']]);
            }
            $this->put($handle, ['# -------------------------------------------------------------']);
            $this->put($handle, array_map(fn(array $c) => $c['label'], $section['columns']));

            foreach ($section['rows'] as $row) {
                $line = [];

                foreach ($section['columns'] as $column) {
                    $cell = $row[$column['key']] ?? '';
                    $line[] = $this->csvSafe(is_array($cell) ? (string) ($cell['text'] ?? '') : (string) $cell);
                }

                $this->put($handle, $line);
            }

            if ($section['truncated']) {
                $this->put($handle, ['# (More rows exist than the export limit; narrow the filters to see all records)']);
            }

            $this->put($handle, []);
            $tableNumber++;
        }

        if ($this->notes !== []) {
            $this->put($handle, ['# -------------------------------------------------------------']);
            $this->put($handle, ['# REPORT NOTES']);
            $this->put($handle, ['# -------------------------------------------------------------']);
            foreach ($this->notes as $note) {
                $this->put($handle, ['# Note', $note]);
            }
        }
    }

    /**
     * @param  resource  $handle
     * @param  array<int, mixed>  $row
     */
    private function put($handle, array $row): void
    {
        // Explicit separator, enclosure and escape: PHP 8.4 deprecates relying on the default escape.
        fputcsv($handle, $row, ',', '"', '\\');
    }

    /** Stops spreadsheet programs from running a cell that starts like a formula. */
    private function csvSafe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '@'], true) ? "'" . $value : $value;
    }

    /**
     * Charts derived from the headline numbers and from each table's main count column.
     *
     * @return list<array{title: string, kind: string, valueLabel: ?string, points: list<array{key: string, label: string, value: float}>}>
     */
    private function charts(): array
    {
        $charts = $this->charts;

        if ($charts === []) {
            $summary = [];

            foreach ($this->cards as $index => $card) {
                if (is_int($card['value']) || is_float($card['value'])) {
                    $summary[] = [
                        'key' => 'card-' . $index,
                        'label' => $card['label'],
                        'value' => (float) $card['value'],
                    ];
                }
            }

            if (count($summary) >= 2) {
                $charts[] = [
                    'title' => 'Summary',
                    'kind' => 'column',
                    'valueLabel' => null,
                    'points' => array_slice($summary, 0, 8),
                ];
            }
        }

        foreach ($this->sections as $index => $section) {
            if (!$this->sectionCharts) {
                break;
            }

            $chart = $this->sectionChart($index, $section);

            if ($chart !== null) {
                $charts[] = $chart;
            }

            if (count($charts) >= 5) {
                break;
            }
        }

        return $charts;
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array{title: string, kind: string, valueLabel: ?string, points: list<array{key: string, label: string, value: float}>}|null
     */
    private function sectionChart(int $index, array $section): ?array
    {
        $rows = $section['rows'];

        if (count($rows) < 2) {
            return null;
        }

        $numericKeys = [];
        $textKeys = [];

        foreach ($section['columns'] as $column) {
            $key = $column['key'];
            $numbers = 0;
            $texts = 0;

            foreach ($rows as $row) {
                $cell = $row[$key] ?? null;

                if ($cell === null || $cell === '' || $cell === '—') {
                    continue;
                }

                if (!is_array($cell) && $this->cellNumber($cell) !== null) {
                    $numbers++;
                } else {
                    $texts++;
                }
            }

            if ($numbers > 0 && $texts === 0) {
                $numericKeys[] = $key;
            } elseif ($texts > 0) {
                $textKeys[] = $key;
            }
        }

        if ($numericKeys === [] || $textKeys === []) {
            return null;
        }

        $valueKey = $numericKeys[0];

        foreach (['total', 'count', 'overdue', 'open', 'late', 'completed', 'tasks', 'value'] as $candidate) {
            if (in_array($candidate, $numericKeys, true)) {
                $valueKey = $candidate;
                break;
            }
        }

        $labelKey = $textKeys[0];

        foreach (['name', 'title', 'label', 'assignee', 'project', 'department', 'unit', 'status'] as $candidate) {
            if (in_array($candidate, $textKeys, true)) {
                $labelKey = $candidate;
                break;
            }
        }

        $points = [];

        foreach ($rows as $rowIndex => $row) {
            $value = $this->cellNumber($row[$valueKey] ?? null);

            if ($value === null || $value == 0.0) {
                continue;
            }

            $label = $this->flatCell($row[$labelKey] ?? null);
            $points[] = [
                'key' => $index . '-' . $rowIndex,
                'label' => $label === '' ? 'Row ' . ($rowIndex + 1) : $label,
                'value' => $value,
            ];
        }

        if (count($points) < 2) {
            return null;
        }

        usort($points, fn(array $a, array $b): int => $b['value'] <=> $a['value']);

        if (count($points) > 8) {
            $points = array_slice($points, 0, 8);
        }

        $valueLabel = null;

        foreach ($section['columns'] as $column) {
            if ($column['key'] === $valueKey) {
                $valueLabel = $column['label'];
            }
        }

        return [
            'title' => $section['title'],
            'kind' => $this->barCharts || count($points) > 6 ? 'bar' : 'donut',
            'valueLabel' => $valueLabel,
            'points' => $points,
        ];
    }

    private function flatCell(mixed $cell): string
    {
        if (is_array($cell)) {
            return (string) ($cell['text'] ?? '');
        }

        if (is_int($cell)) {
            return (string) $cell;
        }

        if (is_float($cell)) {
            $formatted = rtrim(rtrim(number_format($cell, 4, '.', ''), '0'), '.');

            return $formatted === '' ? '0' : $formatted;
        }

        return $cell === null ? '' : (string) $cell;
    }

    private function cellNumber(mixed $cell): ?float
    {
        if (is_int($cell) || is_float($cell)) {
            return (float) $cell;
        }

        if (is_string($cell) && is_numeric($cell)) {
            return (float) $cell;
        }

        return null;
    }

    private function safeHref(string $href): bool
    {
        return $href !== ''
            && str_starts_with($href, '/')
            && !str_starts_with($href, '//')
            && preg_match('/[\s<>"\']/', $href) !== 1;
    }

    /**
     * @param  array<string, string>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{key: string, label: string, align: string}>
     */
    private function describeColumns(array $columns, array $rows): array
    {
        $described = [];

        foreach ($columns as $key => $label) {
            $numeric = false;
            $other = false;

            foreach ($rows as $row) {
                $value = $row[$key] ?? null;

                if ($value === null || $value === '' || $value === '—') {
                    continue;
                }

                if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?[\d.,]+%?$/', $value) === 1)) {
                    $numeric = true;
                } else {
                    $other = true;
                    break;
                }
            }

            $described[] = [
                'key' => (string) $key,
                'label' => $label,
                'align' => $numeric && !$other ? 'right' : 'left',
            ];
        }

        return $described;
    }
}
