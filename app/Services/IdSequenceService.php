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

        return $this->nextWithDefinition($key, $definition, $date);
    }

    /**
     * Issue the next number for a sequence whose prefix is resolved at runtime
     * (for example one item-code sequence per inventory category).
     *
     * @param  array{prefix: string, padding?: int, yearly?: bool}  $definition
     */
    public function nextWithDefinition(string $key, array $definition, ?CarbonInterface $date = null): string
    {
        if (! isset($definition['prefix'])) {
            throw new InvalidArgumentException("The ID sequence definition for [{$key}] requires a prefix.");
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
