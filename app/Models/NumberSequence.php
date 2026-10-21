<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NumberSequence extends Model
{
    protected $table = 'crm_number_sequences';

    protected $primaryKey = 'entity';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'entity',
        'prefix',
        'padding',
        'last_value',
    ];
}
