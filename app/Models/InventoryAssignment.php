<?php

namespace App\Models;

use App\Enums\ItemCondition;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'item_id',
    'inventory_serial_id',
    'quantity_assigned',
    'active_item_id',
    'active_serial_id',
    'employee_id',
    'issued_by',
    'received_by',
    'assigned_at',
    'expected_return_at',
    'returned_at',
    'condition_before',
    'condition_after',
    'notes',
    'return_notes',
])]
class InventoryAssignment extends Model
{
    use Audited, HasFactory;

    protected $table = 'inventory_assignments';

    protected static function booted(): void
    {
        static::saving(function (self $assignment): void {
            // Keep lookup keys aligned with the active assignment and serialized unit.
            $isActive = $assignment->returned_at === null;
            $assignment->active_serial_id = $isActive ? $assignment->inventory_serial_id : null;
            $assignment->active_item_id = $isActive && $assignment->inventory_serial_id === null
                ? $assignment->item_id
                : null;
        });
    }

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'expected_return_at' => 'date',
            'returned_at' => 'datetime',
            'quantity_assigned' => 'decimal:4',
            'condition_before' => ItemCondition::class,
            'condition_after' => ItemCondition::class,
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(InventorySerial::class, 'inventory_serial_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isActive(): bool
    {
        return $this->returned_at === null;
    }

    public function isOverdue(): bool
    {
        return $this->expected_return_at !== null
            && $this->returned_at === null
            && $this->expected_return_at->isPast();
    }
}
