<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class AccountExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'ID',
        'Name',
        'Email',
        'Status',
        'Invited At',
        'Invitation Accepted At',
        'Deactivated At',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Accounts';
    }

    /**
     * @param  User  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var User $record */
        $record = $model;

        return [
            $record->id,
            $record->name,
            $record->email,
            $record->accountStatus(),
            $record->invited_at?->toDateTimeString() ?? '',
            $record->invitation_accepted_at?->toDateTimeString() ?? '',
            $record->deactivated_at?->toDateTimeString() ?? '',
            $record->created_at?->toDateTimeString() ?? '',
        ];
    }
}

