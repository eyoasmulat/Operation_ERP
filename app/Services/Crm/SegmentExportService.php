<?php

namespace App\Services\Crm;

use App\Models\CrmSegment;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class SegmentExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Segment Name',
        'Description',
        'Target Entity',
        'Segment Type',
        'Audience Size',
        'Status',
        'Owner',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Segments';
    }

    /**
     * @param  CrmSegment  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var CrmSegment $s */
        $s = $model;

        return [
            $s->name,
            $s->description,
            ucfirst($s->entity_type),
            ucfirst($s->segment_type),
            $s->members_count ?? 0,
            $s->is_active ? 'Active' : 'Inactive',
            $s->owner?->name,
            $s->created_at?->toDateString() ?? (string) $s->created_at,
        ];
    }
}
