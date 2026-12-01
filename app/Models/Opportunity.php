<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCrmAccess;
use Database\Factories\OpportunityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Opportunity extends Model implements AccessControlled
{
    use Audited;
    use HasCrmAccess;

    public static function crmAssigneeScopeType(): ?string
    {
        return 'crm_opportunity_assignee';
    }

    /** @use HasFactory<OpportunityFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'name',
        'lead_id',
        'customer_id',
        'organization_id',
        'primary_contact_id',
        'pipeline_stage_id',
        'opportunity_status',
        'deal_type',
        'tender_reference',
        'estimated_amount',
        'probability',
        'currency',
        'expected_close_date',
        'actual_close_date',
        'notes',
        'lost_reason',
        'closed_lost_reason_id',
        'won_at',
        'lost_at',
        'owner_id',
        'assigned_to_id',
        'organizational_unit_id',
        'project_id',
        'created_by_user_id',
        'updated_by_user_id',
        'campaign_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estimated_amount' => 'decimal:2',
            'probability' => 'decimal:2',
            'expected_close_date' => 'date',
            'actual_close_date' => 'date',
            'won_at' => 'datetime',
            'lost_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<FinanceInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(FinanceInvoice::class, 'opportunity_id');
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function primaryContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'primary_contact_id');
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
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
     * @return HasMany<OpportunityLineItem, $this>
     */
    public function lineItems(): HasMany
    {
        return $this->hasMany(OpportunityLineItem::class);
    }

    /**
     * @return HasMany<OpportunityStageHistory, $this>
     */
    public function stageHistories(): HasMany
    {
        return $this->hasMany(OpportunityStageHistory::class)->latest('created_at');
    }

    /**
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'related');
    }

    public function activityLinks(): HasMany
    {
        return $this->hasMany(ActivityLink::class);
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
