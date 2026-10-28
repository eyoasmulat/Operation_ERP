<?php

namespace App\Services\Documents;

use App\Authorization\AccessResolver;
use App\Models\BusinessDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;


final class DocumentAccess
{
    public function __construct(private readonly AccessResolver $access) {}

    /** @return Builder<BusinessDocument> */
    public function visibleTo(User $user): Builder
    {
        $query = $this->access->capable($user, 'documents.view_all')
            ? BusinessDocument::query()
            : BusinessDocument::query()->accessibleBy($user, 'documents.view');

        if (! $this->access->capable($user, 'documents.view_confidential')) {
            $query->where(fn (Builder $w) => $w
                ->where('business_documents.confidentiality', '!=', 'confidential')
                ->orWhere('business_documents.owner_id', $user->getKey()));
        }

        return $query;
    }

    /** $ability is one of: view, download, update, delete, approve, share. */
    public function allows(User $user, BusinessDocument $document, string $ability): bool
    {
        if ($document->isConfidential()
            && (int) $document->owner_id !== (int) $user->getKey()
            && ! $user->can('documents.view_confidential')) {
            return false;
        }

        if ($user->can("documents.{$ability}", $document)) {
            // download and edit rights are only meaningful for a document the person may also see.
            return $ability === 'view' || $this->canView($user, $document);
        }

        // Legacy: view_all grants viewing and downloading everything that is not confidential.
        return in_array($ability, ['view', 'download'], true)
            && $user->can('documents.view_all')
            && $user->can("documents.{$ability}");
    }

    private function canView(User $user, BusinessDocument $document): bool
    {
        return $user->can('documents.view', $document) || $user->can('documents.view_all');
    }
}
