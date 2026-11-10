<?php

namespace App\Services\Dashboard;

use App\Authorization\AccessResolver;
use App\Models\User;

/** Modules register their metrics here; the dashboard core never needs to know about a module. */
final class MetricRegistry
{
    /** @var array<string, Metric> */
    private array $metrics = [];

    public function __construct(private readonly AccessResolver $access) {}

    public function register(Metric $metric): void
    {
        $this->metrics[$metric->key] = $metric;
    }

    public function get(string $key): ?Metric
    {
        return $this->metrics[$key] ?? null;
    }

    /** @return array<string, Metric> */
    public function all(): array
    {
        return $this->metrics;
    }

    /** Metrics whose module permission the user holds. @return array<string, Metric> */
    public function availableTo(User $user): array
    {
        return array_filter($this->metrics, fn (Metric $m) => $this->access->capable($user, $m->permission, includeImplied: false));
    }
}
