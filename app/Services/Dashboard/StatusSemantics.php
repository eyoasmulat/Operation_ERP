<?php

namespace App\Services\Dashboard;

/** Single place the dashboard asks "which status keys mean X?". Reads the same config the list pages read. */
final class StatusSemantics
{
    /**
     * @return list<string>
     */
    public function closed(string $module): array
    {
        return array_values(array_map('strval', (array) config("{$module}.statuses.closed", [])));
    }

    /**
     * @return list<string>
     */
    public function keys(string $module, string $semantic): array
    {
        return array_values(array_map('strval', (array) config("dashboard.semantics.{$module}.{$semantic}", [])));
    }

    /** A NOT IN list is never empty (an empty list is invalid SQL on some drivers). */
    public function safe(array $keys): array
    {
        return $keys === [] ? ['__none__'] : $keys;
    }
}
