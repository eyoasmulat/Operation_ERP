<?php

namespace App\Services\Documents;

use App\Models\BusinessDocument;
use App\Models\BusinessDocumentVersion;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\StatusTransitions;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Everything that changes a controlled document. Controllers authorize; this class enforces the rules. */
final class DocumentService
{
    private const STATUS_TYPE = 'document';

    public function __construct(
        private readonly DocumentNumbering $numbering,
        private readonly StatusTransitions $statuses,
        private readonly AuditTrail $audit,
        private readonly NotificationDispatcher $notifier,
        private readonly DocumentLinker $linker,
        private readonly WorkflowEngine $workflow,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated metadata
     * @param  list<array{type: string, id: int}>  $links
     */
    public function create(User $actor, array $data, ?UploadedFile $file = null, array $links = []): BusinessDocument
    {
        $isLink = $file === null;

        // A link document stores no file, so the file columns stay empty and no version is recorded.
        $stored = $isLink
            ? ['path' => null, 'original_name' => null, 'mime_type' => null, 'size' => 0, 'checksum' => null]
            : $this->store($file);

        try {
            return DB::transaction(function () use ($actor, $data, $stored, $links, $isLink): BusinessDocument {
                $document = BusinessDocument::query()->create([
                    'document_number' => $this->numbering->issue((string) $data['document_type']),
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'document_type' => $data['document_type'],
                    'category' => $data['category'],
                    'tags' => $this->tags($data['tags'] ?? null),
                    'document_date' => $data['document_date'] ?? now()->toDateString(),
                    'status' => $this->statuses->initial(self::STATUS_TYPE),
                    'confidentiality' => $data['confidentiality'] ?? 'internal',
                    'owner_id' => $data['owner_id'] ?? $actor->getKey(),
                    'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
                    'reviewer_user_id' => $data['reviewer_user_id'] ?? null,
                    'expires_on' => $data['expires_on'] ?? null,
                    'review_due_on' => $data['review_due_on'] ?? null,
                    'current_version' => $isLink ? 0 : 1,
                    'url' => $isLink ? (string) $data['url'] : null,
                    'uploaded_by' => $actor->getKey(),
                ] + $stored);

                if (! $isLink) {
                    $this->recordVersion($document, 1, $stored, null, $actor);
                }

                foreach ($links as $link) {
                    $this->linker->link($actor, $document, $link['type'], (int) $link['id']);
                }

                return $document;
            });
        } catch (Throwable $e) {
            if (! $isLink) {
                $this->discard($stored['path']);
            }

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $actor, BusinessDocument $document, array $data): BusinessDocument
    {
        $this->assertNotInReview($document, 'title');

        $allowed = ['title', 'description', 'document_type', 'category', 'tags', 'document_date', 'confidentiality', 'owner_id', 'organizational_unit_id', 'reviewer_user_id', 'expires_on', 'review_due_on', 'url'];
        $changes = array_intersect_key($data, array_flip($allowed));

        // A blank owner on the edit form means "leave the owner as it is", never "no owner".
        if (array_key_exists('owner_id', $changes) && blank($changes['owner_id'])) {
            unset($changes['owner_id']);
        }

        // A blank link means "leave the link as it is"; a link document cannot become a file document here.
        if (array_key_exists('url', $changes) && blank($changes['url'])) {
            unset($changes['url']);
        }

        if (array_key_exists('tags', $changes)) {
            $changes['tags'] = $this->tags($changes['tags']);
        }

        $document->update($changes);

        return $document->refresh();
    }

    /** Uploads a new version. An approved document goes back to draft because the approved file changed. */
    public function addVersion(User $actor, BusinessDocument $document, UploadedFile $file, ?string $note): BusinessDocument
    {
        if (filled($document->url)) {
            throw ValidationException::withMessages(['file' => 'This document stores a link, not a file. Edit the link in the document details instead.']);
        }

        $this->assertNotInReview($document, 'file');

        $stored = $this->store($file);

        try {
            DB::transaction(function () use ($actor, $document, $stored, $note): void {
                $fresh = BusinessDocument::query()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();
                $next = (int) $fresh->current_version + 1;
                $before = ['version' => (int) $fresh->current_version, 'status' => $fresh->status];

                $this->recordVersion($fresh, $next, $stored, $note, $actor);

                $changes = $stored + ['current_version' => $next, 'uploaded_by' => $actor->getKey()];

                if ($fresh->status === config('documents.statuses.approved')) {
                    $changes += [
                        'status' => (string) config('documents.statuses.new_version_resets_to', 'draft'),
                        'submitted_at' => null, 'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
                    ];
                }

                $fresh->update($changes);

                $this->audit->record('business_document.version_added', $fresh, $before, [
                    'version' => $next, 'status' => $fresh->status, 'filename' => $stored['original_name'],
                ], $note, $actor);
            });
        } catch (Throwable $e) {
            $this->discard($stored['path']);

            throw $e;
        }

        return $document->refresh();
    }

    public function transition(User $actor, BusinessDocument $document, string $to, ?string $note): BusinessDocument
    {
        $from = (string) $document->status;

        $this->statuses->assertAllowed(self::STATUS_TYPE, $from, $to);
        $this->statuses->assertRequirements(
            self::STATUS_TYPE, $from, $to,
            ['reviewer_user_id' => $document->reviewer_user_id],
            $actor,
            fn (string $permission): bool => $actor->can($permission, $document),
        );
        $this->workflow->assertTransition(self::STATUS_TYPE, $from, $to, [
            'reviewer_user_id' => $document->reviewer_user_id,
            'document_type' => $document->document_type,
            'confidentiality' => $document->confidentiality,
            'owner_id' => $document->owner_id,
        ]);

        if ($to === config('documents.statuses.rejected', 'rejected') && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say why the document is rejected so the owner can fix it.']);
        }

        // The person who uploaded the file in front of them cannot sign it off, unless the company allows it.
        if ($to === config('documents.statuses.approved', 'approved')
            && ! config('documents.allow_self_approval', false)
            && (int) $document->uploaded_by === (int) $actor->getKey()) {
            throw ValidationException::withMessages(['status' => 'A document cannot be approved by the person who uploaded this version. Ask another approver.']);
        }

        $changes = ['status' => $to];

        if ($to === config('documents.statuses.in_review', 'in_review')) {
            $changes += ['submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'decision_note' => null];
        } elseif (in_array($to, [config('documents.statuses.approved', 'approved'), config('documents.statuses.rejected', 'rejected')], true)) {
            $changes += ['decided_by' => $actor->getKey(), 'decided_at' => now(), 'decision_note' => $note];

            $months = (int) config('documents.reminders.default_review_months', 0);

            if ($to === config('documents.statuses.approved', 'approved') && $months > 0 && $document->review_due_on === null) {
                $changes['review_due_on'] = Carbon::today()->addMonths($months)->toDateString();
            }
        } else {
            $changes += ['submitted_at' => null];
        }

        DB::transaction(function () use ($actor, $document, $changes, $from, $to, $note): void {
            $document->update($changes);
            $this->audit->record('business_document.status_changed', $document, ['status' => $from], ['status' => $to], $note, $actor);
        });

        $document = $document->refresh();
        $this->notifyTransition($document, $actor, $to, $note);
        $this->workflow->afterTransition(self::STATUS_TYPE, $document, $from, $to, $actor, ['note' => $note]);

        return $document;
    }

    /** Archive keeps the record, every version and the files; restoring brings it back unchanged. */
    public function archive(User $actor, BusinessDocument $document): void
    {
        DB::transaction(function () use ($actor, $document): void {
            $document->delete();
            $this->audit->record('business_document.archived', $document, null, ['number' => $document->document_number], null, $actor);
        });
    }

    public function restore(User $actor, BusinessDocument $document): void
    {
        $document->restore();
    }

    public function versionFor(BusinessDocument $document, ?int $number): BusinessDocumentVersion
    {
        return BusinessDocumentVersion::query()
            ->where('business_document_id', $document->getKey())
            ->where('version_number', $number ?? $document->current_version)
            ->firstOrFail();
    }

    public function disk(): string
    {
        return (string) config('documents.upload.disk', 'local');
    }

    /** @param  array{path: string, original_name: string, mime_type: ?string, size: int, checksum: string}  $stored */
    private function recordVersion(BusinessDocument $document, int $number, array $stored, ?string $note, User $actor): void
    {
        BusinessDocumentVersion::query()->create($stored + [
            'business_document_id' => $document->getKey(),
            'version_number' => $number,
            'change_note' => $note,
            'uploaded_by' => $actor->getKey(),
        ]);
    }

    /** @return array{path: string, original_name: string, mime_type: ?string, size: int, checksum: string} */
    private function store(UploadedFile $file): array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $name = Str::uuid()->toString().($extension !== '' ? '.'.preg_replace('/[^a-z0-9]/', '', $extension) : '');
        $path = $file->storeAs((string) config('documents.upload.directory', 'controlled-documents'), $name, $this->disk());

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be stored. Try again.']);
        }

        return [
            'path' => $path,
            'original_name' => Str::limit(basename((string) $file->getClientOriginalName()), 250, ''),
            'mime_type' => $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'checksum' => (string) hash_file('sha256', $file->getRealPath()),
        ];
    }

    private function discard(string $path): void
    {
        Storage::disk($this->disk())->delete($path);
    }

    private function assertNotInReview(BusinessDocument $document, string $field): void
    {
        if ($document->status === config('documents.statuses.in_review', 'in_review')) {
            throw ValidationException::withMessages([$field => 'This document is being reviewed. Withdraw it from review before changing it.']);
        }
    }

    /** @return list<string> */
    private function tags(mixed $tags): array
    {
        $list = is_array($tags) ? $tags : explode(',', (string) $tags);

        return array_values(array_unique(array_filter(array_map(fn ($t) => Str::limit(trim((string) $t), 40, ''), $list))));
    }

    private function notifyTransition(BusinessDocument $document, User $actor, string $to, ?string $note): void
    {
        $url = route('documents.show', $document, false);

        if ($to === config('documents.statuses.in_review', 'in_review') && $document->reviewer_user_id !== null) {
            $this->notifier->send(
                'document.review_requested',
                array_filter([User::query()->find($document->reviewer_user_id)]),
                "Document to review: {$document->document_number}",
                "{$actor->name} sent “{$document->title}” for your review.",
                $url, ['document_id' => $document->id], BusinessDocument::class, $document->id,
                "document.review_requested:{$document->id}:{$document->current_version}:".optional($document->submitted_at)->timestamp,
            );

            return;
        }

        if (in_array($to, [config('documents.statuses.approved', 'approved'), config('documents.statuses.rejected', 'rejected')], true)) {
            $word = $to === config('documents.statuses.approved', 'approved') ? 'approved' : 'rejected';

            $this->notifier->send(
                'document.decided',
                array_filter([User::query()->find($document->owner_id), User::query()->find($document->uploaded_by)]),
                "Document {$word}: {$document->document_number}",
                "“{$document->title}” was {$word} by {$actor->name}.".(filled($note) ? " Note: {$note}" : ''),
                $url, ['document_id' => $document->id], BusinessDocument::class, $document->id,
                "document.decided:{$document->id}:{$to}:".optional($document->decided_at)->timestamp,
            );
        }
    }
}
