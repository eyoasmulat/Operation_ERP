<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardLayout extends Model
{
    public const USER = 'user';

    public const DEFAULT = 'default';

    protected $fillable = ['owner_type', 'user_id', 'widgets', 'preferences', 'updated_by'];

    protected function casts(): array
    {
        return [
            'widgets' => 'array',
            'preferences' => 'array',
        ];
    }
}
