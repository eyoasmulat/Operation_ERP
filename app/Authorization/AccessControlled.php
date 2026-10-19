<?php

namespace App\Authorization;


interface AccessControlled
{
    public function accessOwnerUserId(): ?int;

    public function accessOrganizationalUnitId(): ?int;

    /** @return array<string, int|null> e.g. ['project' => 12] */
    public function accessScopes(): array;

    /**
     * Column names used by list queries.
     *
     * @return array{owner?: string, unit?: string, scopes?: array<string, string>}
     */
    public static function accessColumns(): array;
}
