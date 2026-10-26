<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A company non-working day. Working-day leave calculations skip these dates
 * in addition to weekends configured in config/hr.php.
 */
#[Fillable(['date', 'name'])]
class Holiday extends Model
{
    use Audited;

    /** @use HasFactory<HolidayFactory> */
    use HasFactory;

    use HasPlainDates;

    protected function date(): Attribute
    {
        return $this->plainDate();
    }
}
