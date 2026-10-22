<?php

namespace App\Authorization;

enum DataScope: string
{
    case Own = 'own';
    case Unit = 'unit';
    case UnitTree = 'unit_tree';
    case All = 'all';

    /** How administrators read the scope next to a permission: "Create projects — all organizations". */
    public function organizationPhrase(): string
    {
        return match ($this) {
            self::Own => 'own records only',
            self::Unit => 'own organization only',
            self::UnitTree => 'own organization and child organizations',
            self::All => 'all organizations',
        };
    }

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
