<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemSetting extends Model
{
    use Audited;

    /**
     * @var list<string>
     */
    protected $fillable = ['key', 'value', 'updated_by'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * A setting value can be a secret; the explicit system_settings.updated entry carries old/new values with redaction.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['value', 'updated_by'];
    }
}
