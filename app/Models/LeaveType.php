<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of leave (annual, sick, ...). Configuration, not code: administrators
 * create and change these. Types are deactivated, never deleted, so history stays valid.
 */
#[Fillable(['name', 'code', 'description', 'annual_days', 'requires_approval', 'allows_half_day', 'is_active'])]
class LeaveType extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'annual_days' => 'float',
            'requires_approval' => 'boolean',
            'allows_half_day' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /** A type without an annual allowance has no balance limit (usage is still recorded). */
    public function tracksBalance(): bool
    {
        return $this->annual_days !== null;
    }
}
