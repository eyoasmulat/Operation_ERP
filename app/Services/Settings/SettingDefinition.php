<?php

namespace App\Services\Settings;

use App\Enums\SettingType;
use Illuminate\Validation\Rule;


final class SettingDefinition
{
    /** The built-in value, normalized to the same shape the form submits. */
    public readonly mixed $default;

    /**
     * @param  list<string>  $paths  Config paths this setting overrides at runtime. The first one supplies the default.
     * @param  list<array{value: string|int, label: string}>  $options  For select and multiselect types.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $group,
        public readonly string $label,
        public readonly SettingType $type,
        public readonly array $paths,
        mixed $default,
        public readonly string $description = '',
        public readonly array $options = [],
        public readonly ?int $min = null,
        public readonly ?int $max = null,
        public readonly ?string $unit = null,
        public readonly ?string $hint = null,
        public readonly bool $sensitive = false,
        public readonly ?int $maxLength = null,
        public readonly ?string $pattern = null,
        public readonly ?string $patternMessage = null,
    ) {
        $this->default = $this->normalize($default);
    }

    /** @return list<string> */
    public function optionValues(): array
    {
        return array_map(fn (array $option): string => (string) $option['value'], $this->options);
    }

    /**
     * Laravel rules for the submitted value, written against a "value" field so any key shape is safe.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return match ($this->type) {
            SettingType::Boolean => ['value' => ['present', 'boolean']],
            SettingType::Integer => ['value' => array_values(array_filter([
                'required',
                'integer',
                $this->min !== null ? 'min:'.$this->min : null,
                $this->max !== null ? 'max:'.$this->max : null,
            ]))],
            SettingType::String => ['value' => array_values(array_filter([
                'required',
                'string',
                'max:'.($this->maxLength ?? 120),
                $this->pattern !== null ? 'regex:'.$this->pattern : null,
            ]))],
            SettingType::Email => ['value' => ['required', 'string', 'email:rfc', 'max:190']],
            SettingType::Select => ['value' => ['required', Rule::in($this->optionValues())]],
            SettingType::MultiSelect => [
                'value' => ['required', 'array', 'min:1'],
                'value.*' => ['distinct', Rule::in($this->optionValues())],
            ],
        };
    }

    /** Cast a validated value to its canonical stored shape. */
    public function normalize(mixed $value): mixed
    {
        return match ($this->type) {
            SettingType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false,
            SettingType::Integer => (int) $value,
            SettingType::String => trim((string) $value),
            SettingType::Email => strtolower(trim((string) $value)),
            SettingType::Select => $this->optionFor($value),
            SettingType::MultiSelect => $this->selectedOptions($value),
        };
    }

    /**
     * Cheap sanity check for a stored value, used when loading so a corrupted or out-of-date row
     * can never push an invalid value into the running configuration. Failing it means "use the default".
     */
    public function isAcceptable(mixed $value): bool
    {
        return match ($this->type) {
            SettingType::Boolean => is_bool($value),
            SettingType::Integer => is_int($value)
                && ($this->min === null || $value >= $this->min)
                && ($this->max === null || $value <= $this->max),
            SettingType::String => is_string($value) && $value !== ''
                && mb_strlen($value) <= ($this->maxLength ?? 120)
                && ($this->pattern === null || preg_match($this->pattern, $value) === 1),
            SettingType::Email => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            SettingType::Select => (is_string($value) || is_int($value)) && in_array((string) $value, $this->optionValues(), true),
            SettingType::MultiSelect => is_array($value) && $value !== []
                && array_diff(array_map('strval', $value), $this->optionValues()) === [],
        };
    }

    private function optionFor(mixed $value): mixed
    {
        foreach ($this->options as $option) {
            if ((string) $option['value'] === (string) $value) {
                return $option['value'];
            }
        }

        return $value;
    }

    /**
     * Keeps the options' own order and type, so the same choice always compares equal.
     *
     * @return list<string|int>
     */
    private function selectedOptions(mixed $value): array
    {
        $wanted = array_map('strval', is_array($value) ? $value : []);

        return array_values(array_map(
            fn (array $option): string|int => $option['value'],
            array_filter($this->options, fn (array $option): bool => in_array((string) $option['value'], $wanted, true)),
        ));
    }
}
