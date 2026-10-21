<?php

namespace App\Services\Crm;

use App\Models\NumberSequence;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NumberSequenceService
{
    public function next(string $entity): string
    {
        return DB::transaction(function () use ($entity) {
            $sequence = NumberSequence::query()
                ->where('entity', $entity)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                throw new RuntimeException("Missing CRM number sequence for [{$entity}].");
            }

            $sequence->last_value++;
            $sequence->save();

            return $sequence->prefix.str_pad(
                (string) $sequence->last_value,
                $sequence->padding,
                '0',
                STR_PAD_LEFT,
            );
        });
    }
}
