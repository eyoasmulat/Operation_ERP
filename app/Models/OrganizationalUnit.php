<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['parent_id', 'name', 'code', 'type', 'is_active', 'starts_on', 'ends_on', 'lead_employee_profile_id'])]
class OrganizationalUnit extends Model
{
    use Audited;
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationalMembership::class);
    }

    public function unitRoles(): HasMany
    {
        return $this->hasMany(OrganizationalUnitRole::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'lead_employee_profile_id')->withTrashed();
    }

    /**
     * The account that can act and be notified as this unit's lead, or null.
     *
     * `lead_employee_profile_id` is the single stored truth; this only derives the user from it.
     * Exact unit only (no walk up to parent units). Returns null when there is no lead, the lead's
     * profile is archived, the profile has no linked account, or that account is deactivated.
     * Reuses an eager-loaded `lead.user` when present, so batch callers can avoid per-row queries.
     */
    public function leadUser(): ?User
    {
        $lead = $this->lead;

        if ($lead === null || $lead->trashed() || $lead->user_id === null) {
            return null;
        }

        $user = $lead->user;

        return $user instanceof User && $user->deactivated_at === null ? $user : null;
    }

    /**
     * Units that currently count for access: switched on AND inside their start/end
     * window. Both dates are plain Y-m-d values and inclusive. A temporary working
     * group therefore stops giving access the day after it ends, with no job needed.
     *
     * @param  Builder<OrganizationalUnit>  $query
     * @return Builder<OrganizationalUnit>
     */
    public function scopeOperating(Builder $query): Builder
    {
        $table = $this->getTable();
        $today = now()->toDateString();

        return $query
            ->where("{$table}.is_active", true)
            ->where(fn (Builder $q) => $q->whereNull("{$table}.starts_on")->orWhere("{$table}.starts_on", '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull("{$table}.ends_on")->orWhere("{$table}.ends_on", '>=', $today));
    }

    /** @return 'inactive'|'scheduled'|'ended'|'active' */
    public function lifecycleStatus(): string
    {
        $today = now()->toDateString();
        $starts = $this->plainDateValue('starts_on');
        $ends = $this->plainDateValue('ends_on');

        return match (true) {
            ! $this->is_active => 'inactive',
            $starts !== null && $starts > $today => 'scheduled',
            $ends !== null && $ends < $today => 'ended',
            default => 'active',
        };
    }

    public function isOperating(): bool
    {
        return $this->lifecycleStatus() === 'active';
    }

    /** The stored Y-m-d value of a date column, or null. */
    public function plainDateValue(string $column): ?string
    {
        $raw = $this->getAttributes()[$column] ?? null;

        return $raw === null || $raw === '' ? null : substr((string) $raw, 0, 10);
    }

    /**
     * The given unit ids plus every unit below them. Cycle-safe.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function expandWithDescendants(array $ids): array
    {
        $all = array_values(array_unique(array_map('intval', $ids)));
        $frontier = $all;

        while ($frontier !== []) {
            $children = static::query()->whereIn('parent_id', $frontier)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $frontier = array_values(array_diff($children, $all));
            $all = [...$all, ...$frontier];
        }

        return $all;
    }

    /**
     * The given unit ids plus every unit above them. Cycle-safe.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function expandWithAncestors(array $ids): array
    {
        $all = array_values(array_unique(array_map('intval', $ids)));
        $frontier = $all;

        while ($frontier !== []) {
            $parents = static::query()->whereIn('id', $frontier)->whereNotNull('parent_id')->pluck('parent_id')->map(fn ($id) => (int) $id)->all();
            $frontier = array_values(array_diff(array_unique($parents), $all));
            $all = [...$all, ...$frontier];
        }

        return $all;
    }
}
