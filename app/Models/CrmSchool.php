<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCrmAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class CrmSchool extends Model implements AccessControlled
{
    use Audited;
    use HasCrmAccess;
    use SoftDeletes;

    protected $table = 'crm_schools';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'code',
        'name',
        'organization_id',
        'primary_contact_id',
        'customer_id',
        'lead_id',
        'project_id',
        'organizational_unit_id',
        'school_type_id',
        'lead_source_id',
        'contact_name',
        'contact_email',
        'contact_phone',
        'address',
        'bank_manager_name',
        'bank_manager_phone',
        'bank_manager_branch_name',
        'district_name',
        'district_manager_name',
        'district_manager_phone',
        'total_student_count',
        'grade_from',
        'grade_to',
        'sales_owner_id',
        'implementation_owner_id',
        'onboarding_stage',
        'status',
        'stage_entered_at',
        'go_live_at',
        'kyc_status',
        'kyc_token',
        'kyc_sent_at',
        'kyc_received_at',
        'kyc_verified_at',
        'kyc_verified_by',
        'kyc_notes',
        'notes',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'total_student_count' => 'integer',
            'stage_entered_at' => 'datetime',
            'go_live_at' => 'datetime',
            'kyc_sent_at' => 'datetime',
            'kyc_received_at' => 'datetime',
            'kyc_verified_at' => 'datetime',
        ];
    }

    public static function crmOwnerColumn(): string
    {
        return 'sales_owner_id';
    }

    public static function crmAssigneeColumn(): ?string
    {
        return 'implementation_owner_id';
    }

    public static function crmAssigneeScopeType(): ?string
    {
        return 'crm_school_assignee';
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return $this->organizational_unit_id === null ? null : (int) $this->organizational_unit_id;
    }

    public static function accessColumns(): array
    {
        return [
            'owner' => 'sales_owner_id',
            'unit' => 'organizational_unit_id',
            'scopes' => ['crm_school_assignee' => 'id'],
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function primaryContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'primary_contact_id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return BelongsTo<OrganizationalUnit, $this>
     */
    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    /**
     * @return BelongsTo<Lookup, $this>
     */
    public function schoolType(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'school_type_id');
    }

    /**
     * @return BelongsTo<LeadSource, $this>
     */
    public function leadSource(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'lead_source_id');
    }

    /**
     * @return BelongsTo<Lookup, $this>
     */
    public function leadSourceLookup(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'lead_source_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function implementationOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'implementation_owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function kycVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kyc_verified_by');
    }

    /**
     * @return HasMany<CrmSchoolBranch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(CrmSchoolBranch::class, 'school_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CrmSchoolChecklistItem, $this>
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(CrmSchoolChecklistItem::class, 'school_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    public static function stageLabelMap(): array
    {
        $map = collect((array) config('crm_schools.stages', []))
            ->mapWithKeys(fn (array $meta, string $code) => [$code => (string) ($meta['label'] ?? $code)])
            ->all();

        if (Schema::hasTable('crm_school_stages')) {
            foreach (CrmSchoolStage::query()->orderBy('position')->get(['code', 'name']) as $stage) {
                $map[$stage->code] = $stage->name;
            }
        }

        return $map;
    }

    public function stageLabel(): string
    {
        $stages = self::stageLabelMap();

        return (string) ($stages[$this->onboarding_stage] ?? ucfirst(str_replace('_', ' ', (string) $this->onboarding_stage)));
    }

    public function progressPercent(): int
    {
        $items = $this->relationLoaded('checklistItems')
            ? $this->checklistItems
            : $this->checklistItems()->get(['status']);

        $total = $items->count();

        if ($total === 0) {
            return 0;
        }

        $done = $items->whereIn('status', ['completed', 'skipped'])->count();

        return (int) round(($done / $total) * 100);
    }

    public function isOverdue(): bool
    {
        $today = now()->toDateString();

        if ($this->relationLoaded('checklistItems')) {
            return $this->checklistItems
                ->whereNotIn('status', ['completed', 'skipped'])
                ->filter(fn (CrmSchoolChecklistItem $item) => $item->due_date !== null && $item->due_date->toDateString() < $today)
                ->isNotEmpty();
        }

        return $this->checklistItems()
            ->whereNotIn('status', ['completed', 'skipped'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->exists();
    }

    public function overdueStageLabel(): ?string
    {
        $today = now()->toDateString();

        $overdueItem = $this->relationLoaded('checklistItems')
            ? $this->checklistItems
                ->whereNotIn('status', ['completed', 'skipped'])
                ->first(fn (CrmSchoolChecklistItem $item) => $item->due_date !== null && $item->due_date->toDateString() < $today)
            : $this->checklistItems()
                ->whereNotIn('status', ['completed', 'skipped'])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', $today)
                ->orderBy('due_date')
                ->first();

        if ($overdueItem === null) {
            return null;
        }

        $stages = self::stageLabelMap();
        $stageLabel = (string) ($stages[$overdueItem->stage_key] ?? $this->stageLabel());

        return "Stuck in {$stageLabel} Overdue";
    }
}
