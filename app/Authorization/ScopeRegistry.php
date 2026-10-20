<?php

namespace App\Authorization;

use InvalidArgumentException;

final class ScopeRegistry
{
    public const ORGANIZATIONAL_UNIT = 'organizational_unit';

    /** @var array<string, ScopeResolver> */
    private array $resolvers = [];

    public function register(ScopeResolver $resolver): void
    {
        if ($resolver->type() === self::ORGANIZATIONAL_UNIT) {
            throw new InvalidArgumentException('The organizational_unit scope is built in.');
        }

        $this->resolvers[$resolver->type()] = $resolver;
    }

    public function isKnownType(string $type): bool
    {
        return $type === self::ORGANIZATIONAL_UNIT || isset($this->resolvers[$type]);
    }

    /** @return array<string, ScopeResolver> */
    public function all(): array
    {
        return $this->resolvers;
    }
}
