<?php

namespace App\Jobs\Crm;

use App\Models\LeadImportBatch;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\LeadImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Commit a previewed lead import batch, row by row.
 *
 * Each row is its own transaction so one bad row cannot roll back the batch, and
 * processed_rows advances after every row so a retry resumes instead of re-creating.
 */
class ImportLeadsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    public int $tries = 3;

    private const DISK = 'local';

    public function __construct(
        public readonly int $batchId,
        public readonly int $actorId,
    ) {}

    public function handle(LeadImportService $imports): void
    {
        $batch = LeadImportBatch::query()->find($this->batchId);

        if ($batch === null || $batch->isCommitted()) {
            return;
        }

        $previousStatus = (string) $batch->status;

        // Atomic claim: only one worker may take a batch out of preview/failed.
        $claimed = LeadImportBatch::query()
            ->whereKey($batch->id)
            ->whereIn('status', [LeadImportBatch::STATUS_PREVIEWED, LeadImportBatch::STATUS_FAILED])
            ->update(['status' => LeadImportBatch::STATUS_COMMITTING, 'failure_reason' => null]);

        if ($claimed === 0) {
            return;
        }

        $batch->refresh();
        $actor = User::query()->find($this->actorId);

        if ($previousStatus === LeadImportBatch::STATUS_PREVIEWED) {
            // First attempt owns these counters; a retry would otherwise resume from
            // the preview's validation counts instead of its own partial results.
            LeadImportBatch::query()->whereKey($batch->id)->update([
                'created_rows' => 0,
                'error_rows' => 0,
                'duplicate_rows' => 0,
            ]);
            $batch->refresh();
        }

        if ($actor === null) {
            $this->markFailed($batch, 'The user who staged this import no longer exists.');

            return;
        }

        try {
            $this->run($batch, $imports, $actor);
        } catch (Throwable $exception) {
            $this->markFailed($batch, $exception->getMessage());

            throw $exception;
        }
    }

    private function run(LeadImportBatch $batch, LeadImportService $imports, User $actor): void
    {
        $rows = $imports->readRows($batch);
        $imports->warmDuplicateLookups($rows);
        $processed = (int) $batch->processed_rows;

        $directory = 'imports/leads/'.$batch->batch_number;
        Storage::disk(self::DISK)->makeDirectory($directory);

        $errorPath = $directory.'/errors.csv';
        $skippedPath = $directory.'/skipped.csv';

        // A resumed attempt appends so rows reported before the crash are not lost.
        $resuming = $processed > 0
            && Storage::disk(self::DISK)->exists($errorPath)
            && Storage::disk(self::DISK)->exists($skippedPath);
        $mode = $resuming ? 'a' : 'w';

        $errorHandle = fopen(Storage::disk(self::DISK)->path($errorPath), $mode);
        $skippedHandle = fopen(Storage::disk(self::DISK)->path($skippedPath), $mode);

        if ($errorHandle === false || $skippedHandle === false) {
            throw new RuntimeException('Import report files could not be opened for writing.');
        }

        if (! $resuming) {
            fputcsv($errorHandle, ['row', 'issues'], ',', '"', '\\');
            fputcsv($skippedHandle, ['row', 'reason'], ',', '"', '\\');
        }

        $seen = [];
        // A resumed attempt keeps the counts the previous attempt already reported.
        $created = $processed > 0 ? (int) $batch->created_rows : 0;
        $duplicates = $processed > 0 ? (int) $batch->duplicate_rows : 0;
        $errors = $processed > 0 ? (int) $batch->error_rows : 0;

        foreach ($rows as $index => $row) {
            if ($index < $processed) {
                continue; // already handled by a previous attempt
            }

            $rowNumber = $index + 2; // row 1 is the header
            $result = $imports->prepareRow($row, $rowNumber, $seen);

            if ($result['status'] === LeadImportService::STATUS_CREATED) {
                try {
                    $imports->createRow($result['payload'], $actor);
                    $created++;
                } catch (ValidationException $exception) {
                    $messages = $this->flattenMessages($exception);

                    // The intake duplicate gate is the final authority; treat a trip as a skip.
                    if (array_key_exists('confirm_duplicate', $exception->errors())) {
                        $duplicates++;
                        fputcsv($skippedHandle, [$rowNumber, implode(' ', $messages)], ',', '"', '\\');
                    } else {
                        $errors++;
                        fputcsv($errorHandle, [$rowNumber, implode(' ', $messages)], ',', '"', '\\');
                    }
                }
            } elseif ($result['status'] === LeadImportService::STATUS_DUPLICATE) {
                $duplicates++;
                fputcsv($skippedHandle, [$rowNumber, (string) $result['duplicate_reason']], ',', '"', '\\');
            } else {
                $errors++;
                fputcsv($errorHandle, [$rowNumber, implode(' ', $result['errors'])], ',', '"', '\\');
            }

            $processed++;
            LeadImportBatch::query()->whereKey($batch->id)->update(['processed_rows' => $processed]);
        }

        fclose($errorHandle);
        fclose($skippedHandle);

        LeadImportBatch::query()->whereKey($batch->id)->update([
            'status' => LeadImportBatch::STATUS_COMMITTED,
            'processed_rows' => $processed,
            'created_rows' => $created,
            'error_rows' => $errors,
            'duplicate_rows' => $duplicates,
            'error_report_path' => $errorPath,
            'skipped_report_path' => $skippedPath,
            'failure_reason' => null,
            'committed_at' => now(),
        ]);

        $this->notify($actor, $batch, $created, $duplicates, $errors);
    }

    private function notify(User $actor, LeadImportBatch $batch, int $created, int $duplicates, int $errors): void
    {
        $actor->notify(new OperationalAlert(
            eventKey: 'lead.import_complete',
            title: 'Lead Import Complete',
            body: "Batch {$batch->batch_number}: {$created} created, {$duplicates} skipped as duplicates, {$errors} failed.",
            url: route('crm.leads.import.index', ['batch_id' => $batch->id]),
            meta: [
                'batch_number' => $batch->batch_number,
                'created' => $created,
                'duplicates' => $duplicates,
                'errors' => $errors,
            ],
            channels: ['database'],
        ));
    }

    private function markFailed(LeadImportBatch $batch, string $reason): void
    {
        LeadImportBatch::query()->whereKey($batch->id)->update([
            'status' => LeadImportBatch::STATUS_FAILED,
            'failure_reason' => mb_substr($reason, 0, 1000),
        ]);
    }

    /**
     * @return list<string>
     */
    private function flattenMessages(ValidationException $exception): array
    {
        $messages = [];

        foreach ($exception->errors() as $messagesForAttribute) {
            foreach ($messagesForAttribute as $message) {
                $messages[] = (string) $message;
            }
        }

        return $messages;
    }
}
