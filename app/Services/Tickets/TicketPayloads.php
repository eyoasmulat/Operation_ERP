<?php

namespace App\Services\Tickets;

use App\Models\TicketCategory;
use App\Models\TicketFieldDefinition;

final class TicketPayloads
{
    /**
     * @param  list<string>|null  $scopes
     * @return list<array<string, mixed>>
     */
    public static function activeCategories(?array $scopes = null): array
    {
        return TicketCategory::query()
            ->active()
            ->when($scopes !== null, fn ($q) => $q->whereIn('scope', $scopes))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (TicketCategory $c): array => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'scope' => $c->scope,
                'color' => $c->color,
            ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function crmCategories(): array
    {
        return self::activeCategories(['crm', 'all', 'field_service']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function activeFieldDefinitions(): array
    {
        return TicketFieldDefinition::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (TicketFieldDefinition $f): array => [
                'id' => $f->id,
                'key' => $f->key,
                'name' => $f->name,
                'field_type' => $f->field_type,
                'placeholder' => $f->placeholder,
                'options' => $f->options,
                'is_required' => $f->is_required,
                'is_filterable' => $f->is_filterable,
                'show_in_table' => $f->show_in_table,
            ])->all();
    }
}
