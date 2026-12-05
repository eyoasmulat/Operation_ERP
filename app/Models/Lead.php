<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Enums\LeadStatus;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCrmAccess;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Lead extends Model implements AccessControlled
{
    use Audited;
    use HasCrmAccess;

    public static function crmAssigneeScopeType(): ?string
    {
        return 'crm_lead_assignee';
    }

    /** @use HasFactory<LeadFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'source_id',
        'status',
        'first_name',
        'last_name',
        'email',
        'phone',
        'company_name',
        'title',
        'notes',
        'qualification_notes',
        'disqualification_reason',
        'requirements',
        'expected_close_date',
        'budget_amount',
        'budget_min',
        'budget_max',
        'budget_currency',
        'raw_intake',
        'organization_id',
        'contact_id',
        'customer_id',
        'owner_id',
        'assigned_to_id',
        'organizational_unit_id',
        'created_by_user_id',
        'updated_by_user_id',
        'converted_at',
        'converted_organization_id',
        'converted_contact_id',
        'converted_customer_id',
        'converted_opportunity_id',
        'numerical_score',
        'score_badge',
        'score_source',
        'score_override_reason',
        'qualification_progress',
        'first_contacted_at',
        'last_contacted_at',
        'first_response_time_minutes',
        'first_response_sla_alerted_at',
        'stale_alerted_at',
        'first_touch_campaign_id',
        'last_touch_campaign_id',
        'conversion_campaign_id',
        'handoff_status',
        'handoff_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw_intake' => 'array',
            'expected_close_date' => 'date',
            'budget_amount' => 'decimal:4',
            'budget_min' => 'decimal:4',
            'budget_max' => 'decimal:4',
            'converted_at' => 'datetime',
            'first_response_at' => 'datetime',
            'first_contacted_at' => 'datetime',
            'last_contacted_at' => 'datetime',
            'first_response_sla_alerted_at' => 'datetime',
            'stale_alerted_at' => 'datetime',
            'numerical_score' => 'integer',
            'qualification_progress' => 'integer',
            'first_response_time_minutes' => 'integer',
        ];
    }

    /**
     * Status accessor and mutator: returns LeadStatus enum if matches standard case,
     * or string for custom workflow statuses.
     */
    protected function status(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => is_string($value) ? (LeadStatus::tryFrom($value) ?? $value) : $value,
            set: fn ($value) => $value instanceof LeadStatus ? $value->value : (string) $value,
        );
    }

    /**
     * The employee who actually performed the first qualifying response (not owner or assignee).
     *
     * @return BelongsTo<User, $this>
     */
    public function firstResponseBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_response_by');
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function isConverted(): bool
    {
        $val = $this->status instanceof LeadStatus ? $this->status->value : (string) $this->status;

        return $val === LeadStatus::Converted->value || $val === 'converted' || $this->converted_at !== null;
    }

    /**
     * Return all status keys considered active (open) for assignment, capacity, and reporting.
     * Dynamically resolves all non-terminal, non-closed statuses from the workflow engine.
     *
     * @return list<string>
     */
    public static function activeStatuses(): array
    {
        try {
            if (Schema::hasTable('statuses')) {
                $keys = DB::table('statuses')
                    ->where('type', 'lead')
                    ->where('is_active', true)
                    ->where('is_terminal', false)
                    ->where('is_closed', false)
                    ->pluck('key')
                    ->all();

                if (! empty($keys)) {
                    return $keys;
                }
            }
        } catch (\Throwable) {
            // fallback
        }

        return ['new', 'contacted', 'qualified'];
    }

    /**
     * @return BelongsTo<LeadSource, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_id');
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
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function convertedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'converted_customer_id');
    }

    /**
     * @return BelongsTo<Opportunity, $this>
     */
    public function convertedOpportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class, 'converted_opportunity_id');
    }

    /**
     * Opportunities generated from or linked to this lead.
     *
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'lead_id');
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
     * @return HasMany<LeadScoreHistory, $this>
     */
    public function scoreHistories(): HasMany
    {
        return $this->hasMany(LeadScoreHistory::class)->latest();
    }

    /**
     * @return HasMany<LeadAssignmentHistory, $this>
     */
    public function assignmentHistories(): HasMany
    {
        return $this->hasMany(LeadAssignmentHistory::class)->latest('assigned_at');
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function firstTouchCampaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'first_touch_campaign_id');
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function lastTouchCampaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'last_touch_campaign_id');
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function conversionCampaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'conversion_campaign_id');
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
    public function campaignAttributionTouches(): HasMany
    {
        return $this->hasMany(CampaignAttributionTouch::class);
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'lead_product')
            ->using(LeadProduct::class)
            ->withPivot(['product_plan_id', 'plan_name', 'description', 'quantity', 'unit_price', 'discount_amount', 'sort_order'])
            ->orderBy('lead_product.sort_order')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Campaign, $this>
     */
    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class, 'campaign_leads')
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
}
