<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdSequence extends Model
{
    protected $fillable = ['key', 'year', 'prefix', 'padding', 'last_number'];
}
