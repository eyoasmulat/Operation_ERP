<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'label', 'is_active'])]
class OrganizationalUnitType extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
