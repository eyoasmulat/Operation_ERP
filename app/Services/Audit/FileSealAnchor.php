<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\Storage;

/** Appends "date hash" lines to a private file. Enable with AUDIT_SEAL_ANCHOR=App\Services\Audit\FileSealAnchor in config/audit.php. */
final class FileSealAnchor implements SealAnchor
{
    public function anchor(string $periodDate, string $sealHash): void
    {
        Storage::disk('local')->append('audit/seal-anchor.log', $periodDate.' '.$sealHash);
    }
}
