<?php

namespace App\Authorization;

final class PermissionDefinition
{
    public function __construct(
        public readonly string $name,
        public readonly string $module,
        public readonly string $action,
        public readonly string $description = '',
        public readonly bool $critical = false,
        public readonly bool $sensitive = false,
        public readonly string $label = '',
    ) {}
}
