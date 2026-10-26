<?php

namespace App\Services\Audit;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Recomputes every seal. Returns the first problem found, or null when the whole chain is intact. */
final class AuditVerifier
{
    public function __construct(private readonly AuditSealer $sealer) {}

    /** @return array{day: string, message: string, from_id: int|null, to_id: int|null}|null */
    public function firstProblem(): ?array
    {
        $previous = null;

        foreach (DB::table('audit_seals')->orderBy('period_date')->cursor() as $seal) {
            if ($previous !== null) {
                $expected = Carbon::parse($previous->period_date, 'UTC')->addDay()->toDateString();

                if ($seal->period_date !== $expected) {
                    return $this->problem($expected, "Missing seal for {$expected}.", null, null);
                }
            }

            if (($seal->prev_seal_hash ?? null) !== ($previous->seal_hash ?? null)) {
                return $this->problem($seal->period_date, 'The seal chain is broken at this day.', $seal->first_id, $seal->last_id);
            }

            $rows = DB::table('activity_log');

            if ($seal->row_count > 0) {
                $rows->whereBetween('id', [$seal->first_id, $seal->last_id])->where('id', '>', (int) ($previous->last_id ?? 0));
            } else {
                $rows->whereRaw('1 = 0');
            }

            $actual = (clone $rows)->count();

            if ($actual !== (int) $seal->row_count) {
                return $this->problem($seal->period_date, "Entries are missing: sealed {$seal->row_count}, found {$actual}.", $seal->first_id, $seal->last_id);
            }

            if (AuditSealer::sealHash($seal->prev_seal_hash, $this->sealer->digestOf($rows)) !== $seal->seal_hash) {
                return $this->problem($seal->period_date, 'An entry in this range was changed after it was sealed.', $seal->first_id, $seal->last_id);
            }

            $previous = $seal;
        }

        return null;
    }

    /** @return array{day: string, message: string, from_id: int|null, to_id: int|null} */
    private function problem(string $day, string $message, ?int $from, ?int $to): array
    {
        return ['day' => $day, 'message' => $message, 'from_id' => $from, 'to_id' => $to];
    }
}
