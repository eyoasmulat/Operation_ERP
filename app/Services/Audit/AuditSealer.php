<?php

namespace App\Services\Audit;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nightly tamper evidence. Each day's seal covers the audit rows written since the previous seal and
 * is chained to it. The database triggers stop changes; the seal proves nothing was changed behind them.
 */
final class AuditSealer
{
    private const COLUMNS = ['id', 'log_name', 'event', 'subject_type', 'subject_id', 'causer_type', 'causer_id', 'description',
        'attribute_changes', 'properties', 'reason', 'ip_address', 'outcome', 'created_at'];

    /**
     * Seals every unsealed UTC day up to and including $through. Safe to re-run.
     *
     * @return list<object> the seals created by this call
     */
    public function sealThrough(Carbon $through): array
    {
        $created = [];
        $last = DB::table('audit_seals')->orderByDesc('period_date')->first();
        $day = $last !== null
            ? Carbon::parse($last->period_date, 'UTC')->addDay()
            : $this->firstDay();

        if ($day === null) {
            return [];
        }

        $through = $through->copy()->utc()->startOfDay();

        while ($day->lte($through)) {
            $created[] = $this->sealDay($day->copy());
            $day->addDay();
        }

        return $created;
    }

    public function sealDay(Carbon $day): object
    {
        $day = $day->copy()->utc()->startOfDay();
        $existing = DB::table('audit_seals')->where('period_date', $day->toDateString())->first();

        if ($existing !== null) {
            return $existing;
        }

        $previous = DB::table('audit_seals')->where('period_date', '<', $day->toDateString())->orderByDesc('period_date')->first();
        $afterId = (int) ($previous->last_id ?? 0);
        $until = $day->copy()->addDay()->format('Y-m-d H:i:s');

        $rows = DB::table('activity_log')->where('id', '>', $afterId)->where('created_at', '<', $until)->orderBy('id');
        $count = (clone $rows)->count();
        $bounds = (clone $rows)->selectRaw('min(id) as first_id, max(id) as last_id')->first();
        $digest = $this->digestOf($rows);
        $prevHash = $previous->seal_hash ?? null;

        $seal = [
            'period_date' => $day->toDateString(),
            'first_id' => $count === 0 ? null : (int) $bounds->first_id,
            'last_id' => $count === 0 ? $previous->last_id ?? null : (int) $bounds->last_id,
            'row_count' => $count,
            'seal_hash' => self::sealHash($prevHash, $digest),
            'prev_seal_hash' => $prevHash,
        ];

        DB::table('audit_seals')->insert($seal);

        $anchor = config('audit.seal_anchor');

        if (is_string($anchor) && class_exists($anchor)) {
            app($anchor)->anchor($seal['period_date'], $seal['seal_hash']);
        }

        return (object) $seal;
    }

    /** sha256 of the row digests of one sealed range, in id order. */
    public function digestOf($rows): string
    {
        $joined = '';

        (clone $rows)->select(self::COLUMNS)->orderBy('id')->chunk(2000, function ($chunk) use (&$joined): void {
            foreach ($chunk as $row) {
                $joined .= self::rowDigest($row);
            }
        });

        return hash('sha256', $joined);
    }

    public static function rowDigest(object $row): string
    {
        $values = [];

        foreach (self::COLUMNS as $column) {
            $values[] = $row->{$column} ?? null;
        }

        return hash('sha256', (string) json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public static function sealHash(?string $previousHash, string $digest): string
    {
        return hash('sha256', ($previousHash ?? '').':'.$digest);
    }

    private function firstDay(): ?Carbon
    {
        $first = DB::table('activity_log')->min('created_at');

        return $first === null ? null : Carbon::parse($first, 'UTC')->startOfDay();
    }
}
