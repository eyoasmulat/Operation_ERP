<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'entity_type', 'name', 'description', 'version', 'trigger',
    'is_active', 'effective_from', 'effective_to',
])]
class Workflow extends Model
{
    use Audited, HasPlainDates;

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected function effectiveFrom(): Attribute
    {
        return $this->plainDate();
    }

    protected function effectiveTo(): Attribute
    {
        return $this->plainDate();
    }

    public function isCurrentlyEffective(?CarbonInterface $at = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $at ??= now();
        $day = $at->toDateString();

        if ($this->effective_from !== null && $day < $this->effective_from->toDateString()) {
            return false;
        }

        if ($this->effective_to !== null && $day > $this->effective_to->toDateString()) {
            return false;
        }

        return true;
    }
}
