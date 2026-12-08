<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementReceipt extends Model
{
    use Audited;

    protected $fillable = [
        'receipt_number',
        'purchase_order_id',
        'received_date',
        'received_by_user_id',
        'delivery_note_reference',
        'notes',
        'stocked_in_at',
        'stocked_in_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'stocked_in_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ProcurementOrder::class, 'purchase_order_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }

    public function stockInUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stocked_in_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementReceiptItem::class, 'receipt_id')->orderBy('id');
    }
}
