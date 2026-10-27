<?php

namespace App\Reports;

use App\Models\User;

/** Knows every report and which of them a person may run. */
final class ReportRegistry
{
    /** Order in which groups are listed. */
    public const GROUPS = ['Management', 'Operations', 'Delivery', 'CRM', 'HR'];

    /** @var array<string, Report>|null */
    private ?array $instances = null;

    /** @param  list<class-string<Report>>  $classes */
    public function __construct(private readonly array $classes) {}

    /** @return array<string, Report> */
    public function all(): array
    {
        if ($this->instances === null) {
            $this->instances = [];

            foreach ($this->classes as $class) {
                $report = app($class);
                $this->instances[$report->key()] = $report;
            }
        }

        return $this->instances;
    }

    public function find(string $key): ?Report
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, Report> */
    public function availableTo(User $user): array
    {
        return array_filter($this->all(), fn (Report $report) => $report->availableTo($user));
    }
}
