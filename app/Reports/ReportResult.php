<?php

namespace App\Reports;

/**
 * What a report returns: headline numbers, tables and notes. A cell is a scalar, null, or
 * ['text' => ..., 'href' => ...] for a link. Numeric columns are right-aligned automatically.
 */
final class ReportResult
{
    /** @var list<array{label: string, value: int|float|string, hint: ?string, tone: string}> */
    private array $cards = [];

    /** @var list<array<string, mixed>> */
    private array $sections = [];

    /** @var list<string> */
    private array $notes = [];

    public static function make(): self
    {
        return new self;
    }

    /** @param  'neutral'|'good'|'warn'|'bad'  $tone */
    public function card(string $label, int|float|string $value, ?string $hint = null, string $tone = 'neutral'): self
    {
        $this->cards[] = ['label' => $label, 'value' => $value, 'hint' => $hint, 'tone' => $tone];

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
        return $this->cards !== [] || $this->sections !== [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['cards' => $this->cards, 'sections' => $this->sections, 'notes' => $this->notes];
    }

    /** @param  resource  $handle */
    public function writeCsv($handle): void
    {
        if ($this->cards !== []) {
            $this->put($handle, ['Summary']);

            foreach ($this->cards as $card) {
                $this->put($handle, [$card['label'], $card['value'], $card['hint'] ?? '']);
            }
        }

        foreach ($this->sections as $section) {
            $this->put($handle, []);
            $this->put($handle, [$section['title']]);
            $this->put($handle, array_map(fn (array $c) => $c['label'], $section['columns']));

            foreach ($section['rows'] as $row) {
                $line = [];

                foreach ($section['columns'] as $column) {
                    $cell = $row[$column['key']] ?? '';
                    $line[] = $this->csvSafe(is_array($cell) ? (string) ($cell['text'] ?? '') : (string) $cell);
                }

                $this->put($handle, $line);
            }

            if ($section['truncated']) {
                $this->put($handle, ['(more rows exist than the export limit; narrow the filters)']);
            }
        }

        foreach ($this->notes as $note) {
            $this->put($handle, []);
            $this->put($handle, ['Note', $note]);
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
        return $value !== '' && in_array($value[0], ['=', '+', '@'], true) ? "'".$value : $value;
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
                'align' => $numeric && ! $other ? 'right' : 'left',
            ];
        }

        return $described;
    }
}
