<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExecutiveDigestRun extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_READY = 'ready';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_NO_RECIPIENTS = 'no_recipients';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'report_date',
        'timezone',
        'status',
        'snapshot',
        'snapshot_generated_at',
        'finished_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'snapshot' => 'array',
            'snapshot_generated_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(ExecutiveDigestDelivery::class);
    }
}
