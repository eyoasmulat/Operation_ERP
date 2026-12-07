<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'symbol', 'unit_type', 'is_active'])]
class InventoryUnit extends Model
{
    protected $table = 'inventory_units';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
