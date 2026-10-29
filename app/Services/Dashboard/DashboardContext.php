<?php

namespace App\Services\Dashboard;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** What the viewer asked to see: who they are, "mine vs everything I can see", and an optional unit. */
final class DashboardContext
{
    public readonly CarbonImmutable $today;

    public function __construct(
        public readonly User $user,
        public readonly bool $mine = false,
        public readonly ?int $unitId = null,
    ) {
        $this->today = CarbonImmutable::today();
    }

    /**
     * Query string wins; otherwise the viewer's saved preferences apply.
     *
     * @param  array<string, mixed>  $preferences
     */
    public static function fromRequest(Request $request, array $preferences = []): self
    {
        $scope = $request->query('scope', $preferences['scope'] ?? 'all');
        $unit = $request->has('unit') ? $request->integer('unit') : (int) ($preferences['unit'] ?? 0);

        return new self($request->user(), $scope === 'mine', $unit ?: null);
    }

    public function weekStart(): CarbonImmutable
    {
        return $this->today->startOfWeek();
    }

    public function weekEnd(): CarbonImmutable
    {
        return $this->today->endOfWeek();
    }

    /** @return array<string, mixed> */
    public function drillParams(): array
    {
        return array_filter([
            'mine' => $this->mine ? 1 : null,
            'unit' => $this->unitId,
        ], fn ($value) => $value !== null);
    }

    public function cacheKey(): string
    {
        return implode(':', [$this->user->getKey(), $this->mine ? 'mine' : 'all', $this->unitId ?? 'any', $this->today->toDateString()]);
    }
}
