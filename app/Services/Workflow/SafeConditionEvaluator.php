<?php

namespace App\Services\Workflow;

use Illuminate\Validation\ValidationException;

/**
 * Evaluates administrator-defined conditions without executing arbitrary code.
 * Only whitelist fields and comparison operators are accepted.
 */
final class SafeConditionEvaluator
{
    public const OPERATORS = ['eq', 'neq', 'filled', 'blank', 'in', 'not_in', 'gt', 'gte', 'lt', 'lte'];

    /**
     * @param  list<array{field: string, op: string, value?: mixed}>  $conditions
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $allowedFields
     */
    public function assert(array $conditions, array $attributes, array $allowedFields, string $errorField = 'status'): void
    {
        if ($conditions === []) {
            return;
        }

        foreach ($conditions as $index => $condition) {
            if (! is_array($condition)) {
                throw ValidationException::withMessages([$errorField => 'A workflow condition is invalid.']);
            }

            $field = (string) ($condition['field'] ?? '');
            $op = (string) ($condition['op'] ?? '');

            if ($field === '' || ! in_array($field, $allowedFields, true)) {
                throw ValidationException::withMessages([$errorField => "Condition field “{$field}” is not allowed."]);
            }

            if (! in_array($op, self::OPERATORS, true)) {
                throw ValidationException::withMessages([$errorField => "Condition operator “{$op}” is not allowed."]);
            }

            $actual = $attributes[$field] ?? null;
            $expected = $condition['value'] ?? null;

            if (! $this->matches($actual, $op, $expected)) {
                $label = str_replace('_', ' ', preg_replace('/_user_id$|_id$/', '', $field) ?? $field);

                throw ValidationException::withMessages([
                    $errorField => "This status change is blocked by a workflow condition on {$label}.",
                ]);
            }
        }
    }

    /**
     * Normalize and validate condition payloads from the admin form.
     *
     * @param  list<string>  $allowedFields
     * @return list<array{field: string, op: string, value?: mixed}>
     */
    public function normalize(mixed $raw, array $allowedFields): array
    {
        if ($raw === null || $raw === [] || $raw === '') {
            return [];
        }

        if (! is_array($raw)) {
            throw ValidationException::withMessages(['conditions' => 'Conditions must be a list of field comparisons.']);
        }

        $out = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages(['conditions' => 'Each condition must be an object.']);
            }

            $field = trim((string) ($row['field'] ?? ''));
            $op = trim((string) ($row['op'] ?? ''));

            if ($field === '' && $op === '') {
                continue;
            }

            if ($field === '' || ! in_array($field, $allowedFields, true)) {
                throw ValidationException::withMessages(['conditions' => 'Unknown or empty condition field.']);
            }

            if (! in_array($op, self::OPERATORS, true)) {
                throw ValidationException::withMessages(['conditions' => 'Unknown condition operator. Allowed: '.implode(', ', self::OPERATORS).'.']);
            }

            $item = ['field' => $field, 'op' => $op];

            if (! in_array($op, ['filled', 'blank'], true)) {
                if (! array_key_exists('value', $row) || $row['value'] === null || $row['value'] === '') {
                    throw ValidationException::withMessages(['conditions' => "Condition on {$field} needs a value."]);
                }

                $item['value'] = is_string($row['value']) ? trim($row['value']) : $row['value'];
            }

            $out[] = $item;
        }

        return $out;
    }

    private function matches(mixed $actual, string $op, mixed $expected): bool
    {
        return match ($op) {
            'eq' => $this->stringify($actual) === $this->stringify($expected),
            'neq' => $this->stringify($actual) !== $this->stringify($expected),
            'filled' => filled($actual),
            'blank' => blank($actual),
            'in' => in_array($this->stringify($actual), $this->listValues($expected), true),
            'not_in' => ! in_array($this->stringify($actual), $this->listValues($expected), true),
            'gt' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'gte' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            'lt' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            'lte' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            default => false,
        };
    }

    private function stringify(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    /** @return list<string> */
    private function listValues(mixed $expected): array
    {
        if (is_array($expected)) {
            return array_map(fn ($v) => $this->stringify($v), array_values($expected));
        }

        if (is_string($expected)) {
            return array_values(array_filter(array_map('trim', explode(',', $expected)), fn (string $v): bool => $v !== ''));
        }

        return [$this->stringify($expected)];
    }
}
