<?php

namespace App\Services;

use App\Models\IdSequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IdSequenceService
{
    public function next(string $key, ?CarbonInterface $date = null): string
    {
        $definition = config("id_sequences.{$key}");

        if (! is_array($definition)) {
            throw new InvalidArgumentException("No ID sequence is configured for [{$key}].");
        }

        $year = ($definition['yearly'] ?? true) ? ($date ?? now())->year : 0;

        return DB::transaction(function () use ($key, $year, $definition): string {
            IdSequence::query()->insertOrIgnore([
                'key' => $key,
                'year' => $year,
                'prefix' => $definition['prefix'],
                'padding' => $definition['padding'] ?? 4,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = IdSequence::query()
                ->where('key', $key)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            // The row remembers the counter only. Format always follows the current configuration, so a
            // changed prefix or width applies to the next number without touching numbers already issued.
            $sequence->prefix = $definition['prefix'];
            $sequence->padding = $definition['padding'] ?? 4;
            $sequence->last_number++;
            $sequence->save();

            return $this->format($sequence);
        });
    }

    private function format(IdSequence $sequence): string
    {
        $number = str_pad((string) $sequence->last_number, $sequence->padding, '0', STR_PAD_LEFT);

        return $sequence->year > 0
            ? "{$sequence->prefix}-{$sequence->year}-{$number}"
            : "{$sequence->prefix}-{$number}";
    }
}
