<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceImportBatch extends Model
{
    use Audited;

    protected $fillable = [
        'batch_number',
        'import_type',
        'original_filename',
        'total_rows',
        'valid_rows',
        'error_rows',
        'status',
        'payload_json',
        'committed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'error_rows' => 'integer',
            'payload_json' => 'array',
            'committed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
