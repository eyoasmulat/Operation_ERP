<?php

namespace App\Services\Dashboard;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Metric
{
    /**
     * @param  Closure(DashboardContext): Builder  $query  already scoped to what the viewer may see
     * @param  array<string, scalar>  $drill  filters the target list page understands
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $group,
        public readonly string $permission,
        public readonly string $path,
        private readonly Closure $query,
        public readonly array $drill = [],
        public readonly bool $carriesMine = true,
        public readonly bool $carriesUnit = true,
        public readonly string $tone = 'neutral',
        public readonly ?string $hint = null,
    ) {}

    /** @return Builder<Model> */
    public function scopedBuilder(DashboardContext $c): Builder
    {
        return ($this->query)($c);
    }

    public function builder(DashboardContext $c): Builder
    {
        return $c->constrainCreated($this->scopedBuilder($c));
    }

    public function count(DashboardContext $c): int
    {
        return (int) $this->builder($c)->count();
    }

    public function href(DashboardContext $c): string
    {
        $params = $this->drill;

        if ($this->carriesMine && $c->mine) {
            $params['mine'] = 1;
        }

        if ($this->carriesUnit && $c->unitId !== null) {
            $params['unit'] = $c->unitId;
        }

        $params += $c->dateParams();

        return $this->path.($params === [] ? '' : '?'.http_build_query($params));
    }
}
