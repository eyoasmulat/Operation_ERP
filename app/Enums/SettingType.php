<?php

namespace App\Enums;

enum SettingType: string
{
    case String = 'string';
    case Email = 'email';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Select = 'select';
    case MultiSelect = 'multiselect';
}
