<?php

namespace App\Authorization;


enum DataScope: string
{
    case Own = 'own';
    case Unit = 'unit';
    case UnitTree = 'unit_tree';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::Own => 'Own records only',
            self::Unit => 'Records of my organizational unit(s)',
            self::UnitTree => 'My unit(s) and every unit below them',
            self::All => 'All records',
        };
    }
}
