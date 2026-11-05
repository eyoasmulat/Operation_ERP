<?php

namespace App\Support;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Enums\CustomFieldType;
use App\Enums\LeadStatus;
use App\Enums\TicketStatus;
use App\Models\Lookup;
use BackedEnum;
use Illuminate\Support\Facades\Schema;

class CrmOptions
{
    /**
     * @return array{
     *     leadStatuses: list<array{value: string, label: string, color?: string}>,
     *     customerStatuses: list<array{value: string, label: string, color?: string}>,
     *     partyTypes: list<array{value: string, label: string}>,
     *     activityTypes: list<array{value: string, label: string, color?: string}>,
     *     activityStatuses: list<array{value: string, label: string, color?: string}>,
     *     entityTypes: list<array{value: string, label: string}>,
     *     ticketStatuses: list<array{value: string, label: string, color?: string}>,
     *     customFieldTypes: list<array{value: string, label: string}>,
     *     ticketPriorities: list<array{value: string, label: string, color?: string}>,
     *     currencies: list<array{value: string, label: string}>,
     *     defaultCurrency: string
     * }
     */
    public static function catalog(): array
    {
        $currencies = array_values(array_map('strval', (array) config('crm.currencies', ['USD'])));

        $hasLookups = false;
        try {
            $hasLookups = Schema::hasTable('lookups');
        } catch (\Throwable) {
            $hasLookups = false;
        }

        $leadStatuses = $hasLookups && ($opts = Lookup::optionsFor('lead_statuses')) !== []
            ? array_map(fn ($o) => ['value' => $o['code'], 'label' => $o['name'], 'color' => $o['color']], $opts)
            : self::fromEnum(LeadStatus::class);

        $customerStatuses = $hasLookups && ($opts = Lookup::optionsFor('customer_account_statuses')) !== []
            ? array_map(fn ($o) => ['value' => $o['code'], 'label' => $o['name'], 'color' => $o['color']], $opts)
            : self::fromEnum(CustomerStatus::class);

        $activityTypes = $hasLookups && ($opts = Lookup::optionsFor('activity_types')) !== []
            ? array_map(fn ($o) => [
                'value' => $o['code'],
                'label' => $o['name'],
                'color' => $o['color'],
                'requires_due_date' => $o['requires_due_date'],
                'requires_start_end' => $o['requires_start_end'],
                'counts_as_lead_response' => $o['counts_as_lead_response'],
            ], $opts)
            : self::fromEnum(ActivityType::class);

        $activityStatuses = $hasLookups && ($opts = Lookup::optionsFor('activity_statuses')) !== []
            ? array_map(fn ($o) => ['value' => $o['code'], 'label' => $o['name'], 'color' => $o['color']], $opts)
            : self::fromEnum(ActivityStatus::class);

        $priorities = $hasLookups && ($opts = Lookup::optionsFor('priorities')) !== []
            ? array_map(fn ($o) => ['value' => $o['code'], 'label' => $o['name'], 'color' => $o['color']], $opts)
            : self::pairs(['low', 'medium', 'high']);

        return [
            'leadStatuses' => $leadStatuses,
            'customerStatuses' => $customerStatuses,
            'partyTypes' => self::fromEnum(CustomerPartyType::class),
            'activityTypes' => $activityTypes,
            'activityStatuses' => $activityStatuses,
            'entityTypes' => self::fromEnum(CrmEntityType::class),
            'ticketStatuses' => self::fromEnum(TicketStatus::class),
            'customFieldTypes' => self::fromEnum(CustomFieldType::class),
            'ticketPriorities' => $priorities,
            'currencies' => self::pairs($currencies !== [] ? $currencies : ['USD']),
            'defaultCurrency' => self::defaultCurrency(),
        ];
    }

    public static function defaultCurrency(): string
    {
        $default = (string) config('crm.default_currency', 'USD');
        $offered = array_map('strval', (array) config('crm.currencies', ['USD']));

        return in_array($default, $offered, true) ? $default : ($offered[0] ?? 'USD');
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @return list<array{value: string, label: string}>
     */
    private static function fromEnum(string $enum): array
    {
        return array_map(
            fn (BackedEnum $case) => [
                'value' => (string) $case->value,
                'label' => str_replace('_', ' ', (string) $case->value),
            ],
            $enum::cases(),
        );
    }

    /**
     * @param  list<string>  $values
     * @return list<array{value: string, label: string}>
     */
    private static function pairs(array $values): array
    {
        return array_map(
            fn (string $value) => ['value' => $value, 'label' => str_replace('_', ' ', $value)],
            $values,
        );
    }
}
