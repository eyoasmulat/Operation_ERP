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
use BackedEnum;

class CrmOptions
{
    /**
     * @return array<string, list<array{value: string, label: string}>>
     */
    public static function catalog(): array
    {
        return [
            'leadStatuses' => self::fromEnum(LeadStatus::class),
            'customerStatuses' => self::fromEnum(CustomerStatus::class),
            'partyTypes' => self::fromEnum(CustomerPartyType::class),
            'activityTypes' => self::fromEnum(ActivityType::class),
            'activityStatuses' => self::fromEnum(ActivityStatus::class),
            'entityTypes' => self::fromEnum(CrmEntityType::class),
            'ticketStatuses' => self::fromEnum(TicketStatus::class),
            'customFieldTypes' => self::fromEnum(CustomFieldType::class),
            'ticketPriorities' => self::pairs(['low', 'medium', 'high']),
            'currencies' => self::pairs(['USD', 'EUR', 'GBP', 'ETB']),
        ];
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
