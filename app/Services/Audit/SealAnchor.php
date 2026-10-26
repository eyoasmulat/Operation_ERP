<?php

namespace App\Services\Audit;

/** Hook for copying each day's seal hash somewhere outside the database (private file, mail, object storage). */
interface SealAnchor
{
    public function anchor(string $periodDate, string $sealHash): void;
}
