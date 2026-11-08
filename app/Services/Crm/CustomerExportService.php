<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class CustomerExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Customer Number',
        'Customer Name',
        'Party Type',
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
        return 'Customers';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Customer  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Customer $customer */
        $customer = $model;

        return [
            $customer->number,
            $customer->displayName(),
            ucfirst($customer->party_type?->value ?? (string) $customer->party_type),
            ucfirst($customer->status?->value ?? (string) $customer->status),
            $customer->owner?->name ?: '',
            $customer->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}

