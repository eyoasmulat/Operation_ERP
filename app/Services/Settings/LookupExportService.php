<?php

namespace App\Services\Settings;

use App\Models\LeadSource;
use App\Models\Lookup;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class LookupExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Code',
        'Name',
        'Description',
        'Color Tone',
        'Position',
        'Status',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Lookups';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  LeadSource|Lookup  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var LeadSource|Lookup $l */
        $l = $model;

        return [
            $l->code,
            $l->name,
            $l->description ?: '',
            $l->color ?: 'slate',
            $l->position ?? 0,
            $l->is_active ? 'Active' : 'Inactive',
        ];
    }
}
