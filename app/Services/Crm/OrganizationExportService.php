<?php

namespace App\Services\Crm;

use App\Models\Organization;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class OrganizationExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Organization Number',
        'Name',
        'Industry',
        'City',
        'Country',
        'Phone',
        'Email',
        'Website',
        'Contacts Count',
        'Customers Count',
        'Owner',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Organizations';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Organization  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Organization $org */
        $org = $model;

        return [
            $org->number,
            $org->name,
            $org->industry ?: '',
            $org->city ?: '',
            $org->country ?: '',
            $org->phone ?: '',
            $org->email ?: '',
            $org->website ?: '',
            $org->contacts_count ?? $org->contacts()->count(),
            $org->customers_count ?? $org->customers()->count(),
            $org->owner?->name ?: '',
            $org->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}

