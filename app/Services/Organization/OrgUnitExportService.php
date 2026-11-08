<?php

namespace App\Services\Organization;

use App\Models\OrganizationalUnit;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class OrgUnitExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'ID',
        'Unit Name',
        'Code',
        'Type',
        'Lead',
        'Parent',
        'Status',
        'Active',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Units';
    }

    /**
     * @param  OrganizationalUnit  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var OrganizationalUnit $u */
        $u = $model;

        return [
            $u->id,
            $u->name,
            $u->code ?? '',
            $u->type,
            $u->lead?->full_name ?? '',
            $u->parent?->name ?? '',
            ucfirst((string) $u->lifecycleStatus()),
            $u->is_active ? 'Yes' : 'No',
        ];
    }
}
