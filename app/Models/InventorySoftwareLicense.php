<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

#[Fillable([
    'license_no',
    'name',
    'vendor',
    'version',
    'license_type',
    'purchased_seats',
    'purchase_date',
    'purchase_cost',
    'expiry_date',
    'renewal_date',
    'renewal_cost',
    'status',
    'license_key',
    'notes',
    'document_path',
])]
class InventorySoftwareLicense extends Model
{
    use Audited, HasFactory, SoftDeletes;

    protected $table = 'inventory_software_licenses';

    protected $appends = ['assigned_seats', 'available_seats'];

    protected function casts(): array
    {
        return [
            'purchased_seats' => 'integer',
            'purchase_date' => 'date',
            'expiry_date' => 'date',
            'renewal_date' => 'date',
            'purchase_cost' => 'decimal:4',
            'renewal_cost' => 'decimal:4',
        ];
    }

    // Encrypt/decrypt license key
    protected function licenseKey(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Crypt::decryptString($value) : null,
            set: fn (?string $value) => $value ? Crypt::encryptString($value) : null,
        );
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(InventorySoftwareLicenseAssignment::class, 'license_id');
    }

    public function activeAssignments(): HasMany
    {
        return $this->hasMany(InventorySoftwareLicenseAssignment::class, 'license_id')
            ->whereNull('revoked_at');
    }

    public function getAssignedSeatsAttribute(): int
    {
        return $this->activeAssignments()->count();
    }

    public function getAvailableSeatsAttribute(): int
    {
        return max(0, $this->purchased_seats - $this->assigned_seats);
    }

    public function hasAvailableSeats(): bool
    {
        return $this->available_seats > 0;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isExpired(): bool
    {
        return $this->expiry_date && $this->expiry_date < now();
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        return $this->expiry_date
            && $this->expiry_date >= now()
            && $this->expiry_date <= now()->addDays($days);
    }
}
