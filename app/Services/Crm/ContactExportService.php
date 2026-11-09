<?php

namespace App\Services\Crm;

use App\Models\Contact;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class ContactExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Contact Number',
        'First Name',
        'Last Name',
        'Full Name',
        'Title',
        'Organization',
        'Email',
        'Phone',
        'Owner',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Contacts';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Contact  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Contact $contact */
        $contact = $model;

        return [
            $contact->number,
            $contact->first_name,
            $contact->last_name,
            $contact->fullName(),
            $contact->title ?: '',
            $contact->organization?->name ?: '',
            $contact->email ?: '',
            $contact->phone ?: '',
            $contact->owner?->name ?: '',
            $contact->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}

