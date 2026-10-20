<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;


final class AccessChanged
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $action,
        public readonly ?int $actorId,
        public readonly string $subjectType,
        public readonly int|string|null $subjectId,
        public readonly array $details = [],
    ) {}
}
