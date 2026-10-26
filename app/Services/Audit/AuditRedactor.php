<?php

namespace App\Services\Audit;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Stringable;

/** Removes passwords, tokens, API keys and similar secrets from audit data, at any nesting depth. */
final class AuditRedactor
{
    /** Keys whose sibling "value" holds a secret, e.g. ['setting' => 'mail.password', 'value' => '...']. */
    private const NAME_KEYS = ['setting', 'key', 'field'];

    public function redact(mixed $value, ?string $key = null): mixed
    {
        if ($key !== null && $this->isSensitive($key)) {
            return $this->mask();
        }

        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        } elseif ($value instanceof JsonSerializable) {
            $value = $value->jsonSerialize();
        } elseif ($value instanceof Stringable) {
            $value = (string) $value;
        }

        if (is_string($value)) {
            return preg_match('/^\s*(bearer|basic)\s+\S+/i', $value) === 1 ? $this->mask() : $value;
        }

        if (! is_array($value)) {
            return is_object($value) ? null : $value;
        }

        $namesSecret = false;

        foreach (self::NAME_KEYS as $nameKey) {
            if (isset($value[$nameKey]) && is_string($value[$nameKey]) && $this->isSensitive($value[$nameKey])) {
                $namesSecret = true;
            }
        }

        $clean = [];

        foreach ($value as $k => $v) {
            $clean[$k] = match (true) {
                $namesSecret && in_array($k, ['value', 'old', 'new', 'before', 'after'], true) => $this->mask(),
                default => $this->redact($v, is_string($k) ? $k : null),
            };
        }

        return $clean;
    }

    public function isSensitive(string $key): bool
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', strtolower($key)) ?? '';

        foreach ((array) config('audit.sensitive_keys', []) as $fragment) {
            if ($fragment !== '' && str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    private function mask(): string
    {
        return (string) config('audit.redacted_value', '[REDACTED]');
    }
}
