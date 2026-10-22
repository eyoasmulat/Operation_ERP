<?php

namespace App\Authorization;

use App\Models\User;
use Closure;

final class TaskScope implements ScopeResolver
{
    /**
     * @param  list<string>  $implied
     * @param  Closure(User): list<int>  $ids
     */
    public function __construct(
        private readonly string $type,
        private readonly array $implied,
        private readonly Closure $ids,
    ) {}

    public function type(): string
    {
        return $this->type;
    }

    public function userScopeIds(User $user): array
    {
        return array_map('intval', ($this->ids)($user));
    }

    public function impliedPermissions(): array
    {
        return $this->implied;
    }
}
