<?php

namespace App\Services\Access;

use App\Events\AccessChanged;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

trait RecordsAccessChanges
{
    /**
     * @param  array<string, mixed>  $details
     */
    protected function record(string $action, ?User $actor, Model|string $subject, array $details = []): void
    {
        $type = $subject instanceof Model ? $subject->getMorphClass() : $subject;
        $id = $subject instanceof Model ? $subject->getKey() : null;

        DB::afterCommit(fn () => AccessChanged::dispatch($action, $actor?->getKey(), $type, $id, $details));
    }
}
