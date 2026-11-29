<?php

namespace App\Enums;

enum MaintenanceType: string
{
    case General = 'general';
    case Preventive = 'preventive';
    case Corrective = 'corrective';

    public function label(): string
    {
        return match ($this) {
            self::General => 'General',
            self::Preventive => 'Preventive',
            self::Corrective => 'Corrective',
        };
    }
}
