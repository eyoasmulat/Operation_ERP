<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmSchoolBranch extends Model
{
    use Audited;

    protected $table = 'crm_school_branches';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'school_id',
        'name',
        'address',
        'contact_name',
        'contact_phone',
        'student_count',
        'grade_from',
        'grade_to',
        'is_main',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'student_count' => 'integer',
            'is_main' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CrmSchool, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(CrmSchool::class, 'school_id');
    }
}
