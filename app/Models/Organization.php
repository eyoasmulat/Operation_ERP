<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    protected $fillable = ['name', 'website', 'phone'];

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
