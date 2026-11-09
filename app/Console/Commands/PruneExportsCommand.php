<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class PruneExportsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'exports:prune {--hours=24 : Delete exports older than this many hours}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Prune old exported files from storage';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $cutoff = now()->subHours($hours)->getTimestamp();
        $prunedCount = 0;

        // 1. Files on the local disk under 'exports'
        $disk = Storage::disk('local');
        if ($disk->exists('exports')) {
            $allFiles = $disk->allFiles('exports');
            foreach ($allFiles as $file) {
                try {
                    $lastModified = $disk->lastModified($file);
                    if ($lastModified < $cutoff) {
                        $disk->delete($file);
                        $prunedCount++;
                    }
                } catch (\Throwable) {
                    // Ignore transient errors and continue
                }
            }

            // Prune empty directories under exports
            foreach ($disk->allDirectories('exports') as $directory) {
                try {
                    if (empty($disk->allFiles($directory)) && empty($disk->directories($directory))) {
                        $disk->deleteDirectory($directory);
                    }
                } catch (\Throwable) {
                    // Ignore transient errors
                }
            }
        }

        // 2. Direct storage_path('app/exports') if any files reside outside the 'local' disk root
        $rawPath = storage_path('app/exports');
        if (File::isDirectory($rawPath)) {
            $files = File::allFiles($rawPath);
            foreach ($files as $file) {
                try {
                    if ($file->getMTime() < $cutoff) {
                        File::delete($file->getRealPath());
                        $prunedCount++;
                    }
                } catch (\Throwable) {
                    // Ignore transient errors
                }
            }
        }

        $this->info("Pruned {$prunedCount} old export file(s) older than {$hours} hour(s).");

        return self::SUCCESS;
    }
}
