<?php

namespace App\Services\Crm;

use App\Models\Product;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class ProductExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Name',
        'SKU',
        'Description',
        'Type',
        'Unit Price',
        'Currency',
        'Status',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Products';
    }

    /**
     * @param  Product  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Product $p */
        $p = $model;

        return [
            $p->name,
            $p->sku,
            $p->description,
            $p->type,
            $p->unit_price,
            $p->currency,
            $p->is_active ? 'Active' : 'Inactive',
            $p->created_at?->toDateString() ?? (string) $p->created_at,
        ];
    }
}
