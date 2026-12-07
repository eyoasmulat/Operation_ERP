<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadImportBatch extends Model
{
    use Audited;

    public const STATUS_PREVIEWED = 'previewed';

    public const STATUS_COMMITTING = 'committing';

    public const STATUS_COMMITTED = 'committed';

    public const STATUS_FAILED = 'failed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'batch_number',
        'original_filename',
        'file_path',
        'status',
        'total_rows',
        'valid_rows',
        'error_rows',
        'duplicate_rows',
        'processed_rows',
        'created_rows',
        'payload_json',
        'error_report_path',
        'skipped_report_path',
        'failure_reason',
        'committed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'error_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'processed_rows' => 'integer',
            'created_rows' => 'integer',
            'payload_json' => 'array',
            'committed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCommitted(): bool
    {
        return $this->status === self::STATUS_COMMITTED;
    }

    public function canCommit(): bool
    {
        // A failed batch may be retried: processed_rows preserves its resume point.
        return in_array($this->status, [self::STATUS_PREVIEWED, self::STATUS_FAILED], true);
    }
}
