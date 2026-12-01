<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCrmAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Campaign extends Model implements AccessControlled
{
    use Audited;
    use HasCrmAccess;
    use HasFactory, SoftDeletes;

    public static function crmAssigneeScopeType(): ?string
    {
        return 'crm_campaign_assignee';
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'name',
        'code',
        'type',
        'channel',
        'objective',
        'status',
        'owner_id',
        'assigned_to_id',
        'organizational_unit_id',
        'project_id',
        'start_date',
        'end_date',
        'currency',
        'planned_budget',
        'actual_spend',
        'target_audience_summary',
        'target_segment_id',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'planned_budget' => 'decimal:2',
            'actual_spend' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return BelongsTo<CrmSegment, $this>
     */
    public function targetSegment(): BelongsTo
    {
        return $this->belongsTo(CrmSegment::class, 'target_segment_id');
    }

    /**
     * @return HasMany<CampaignLead, $this>
     */
    public function campaignLeads(): HasMany
    {
        return $this->hasMany(CampaignLead::class);
    }

    /**
     * @return HasMany<CampaignAttributionTouch, $this>
     */
    public function attributionTouches(): HasMany
    {
        return $this->hasMany(CampaignAttributionTouch::class);
    }

    /**
     * @return BelongsToMany<Lead, $this>
     */
    public function leads(): BelongsToMany
    {
        return $this->belongsToMany(Lead::class, 'campaign_leads')
            ->withPivot([
                'touch_type',
                'member_status',
                'sales_handoff_reason',
                'handoff_reviewed_by_user_id',
                'handoff_reviewed_at',
                'responded_at',
            ])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'campaign_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
