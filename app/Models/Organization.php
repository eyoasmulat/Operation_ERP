<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCrmAccess;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model implements AccessControlled
{
    use Audited;
    use HasCrmAccess;

    public static function crmAssigneeColumn(): ?string
    {
        return null;
    }

    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'name',
        'legal_name',
        'tax_identifier',
        'email',
        'phone',
        'website',
        'industry',
        'industry_id',
        'organization_type_id',
        'country_code',
        'city',
        'country',
        'address',
        'address_line_1',
        'address_line_2',
        'region',
        'postal_code',
        'is_active',
        'notes',
        'owner_id',
        'organizational_unit_id',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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
     * @return BelongsTo<Lookup, $this>
     */
    public function industryLookup(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'industry_id');
    }

    /**
     * @return BelongsTo<Lookup, $this>
     */
    public function organizationType(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'organization_type_id');
    }

    /**
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @return HasOne<Customer, $this>
     */
    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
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
}
