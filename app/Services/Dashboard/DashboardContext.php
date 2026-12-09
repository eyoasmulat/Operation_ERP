<?php

namespace App\Services\Dashboard;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** What the viewer asked to see: who they are, "mine vs everything I can see", and an optional unit. */
final class DashboardContext
{
    public readonly CarbonImmutable $today;

    public function __construct(
        public readonly User $user,
        public readonly bool $mine = false,
        public readonly ?int $unitId = null,
        public readonly ?string $createdFrom = null,
        public readonly ?string $createdTo = null,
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

        $hasExplicitDates = $request->exists('created_from') || $request->exists('created_to');
        $today = CarbonImmutable::today();

        $createdFrom = $hasExplicitDates
            ? $request->query('created_from')
            : $today->startOfMonth()->toDateString();

        $createdTo = $hasExplicitDates
            ? $request->query('created_to')
            : $today->endOfMonth()->toDateString();

        return new self(
            $request->user(),
            $scope === 'mine',
            $unit ?: null,
            is_string($createdFrom) && $createdFrom !== '' ? $createdFrom : null,
            is_string($createdTo) && $createdTo !== '' ? $createdTo : null,
        );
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
        ] + $this->dateParams(), fn ($value) => $value !== null);
    }

    /** @return array<string, string> */
    public function dateParams(): array
    {
        return array_filter([
            'created_from' => $this->createdFrom,
            'created_to' => $this->createdTo,
        ], fn ($value) => $value !== null);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrainCreated(Builder $query): Builder
    {
        $createdAt = $query->getModel()->qualifyColumn('created_at');

        if ($this->createdFrom !== null) {
            $query->whereDate($createdAt, '>=', $this->createdFrom);
        }

        if ($this->createdTo !== null) {
            $query->whereDate($createdAt, '<=', $this->createdTo);
        }

        return $query;
    }

    public function withDateParams(string $url): string
    {
        $params = $this->dateParams();

        if ($params === []) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($params);
    }

    public function cacheKey(): string
    {
        return implode(':', [
            $this->user->getKey(),
            $this->mine ? 'mine' : 'all',
            $this->unitId ?? 'any',
            $this->createdFrom ?? 'from-any',
            $this->createdTo ?? 'to-any',
            $this->today->toDateString(),
        ]);
    }
}
