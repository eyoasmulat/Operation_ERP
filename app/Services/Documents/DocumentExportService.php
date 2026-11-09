<?php

namespace App\Services\Documents;

use App\Models\BusinessDocument;
use App\Models\DocumentType;
use App\Services\StatusTransitions;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class DocumentExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Document Number',
        'Title',
        'Type',
        'Category',
        'Status',
        'Owner',
        'Department',
        'Current Version',
        'Confidentiality',
        'Document Date',
        'Expires On',
        'Review Due On',
        'Created At',
    ];

    public function __construct(
        private readonly StatusTransitions $statuses
    ) {}

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Documents';
    }

    /**
     * @param  BusinessDocument  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var BusinessDocument $record */
        $record = $model;
        $statusLabels = $this->statuses->labels('document');
        $typeNames = DocumentType::query()->pluck('name', 'slug');

        $typeName = $typeNames->get($record->document_type) ?? ucwords(str_replace(['_', '-'], ' ', (string) $record->document_type));

        return [
            $record->document_number,
            $record->title,
            $typeName,
            $record->category ?? '',
            $statusLabels[$record->status] ?? $record->status,
            $record->owner?->name ?? '',
            $record->unit?->name ?? '',
            (int) $record->current_version,
            $record->confidentiality ?? 'internal',
            $record->document_date?->format('Y-m-d') ?? '',
            $record->expires_on?->format('Y-m-d') ?? '',
            $record->review_due_on?->format('Y-m-d') ?? '',
            $record->created_at?->toDateTimeString() ?? '',
        ];
    }
}

