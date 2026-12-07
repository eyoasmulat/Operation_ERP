<?php

namespace App\Services\Inventory;

use App\Models\InventoryCategory;
use App\Services\IdSequenceService;
use InvalidArgumentException;

/**
 * Generates immutable, human-readable item codes in the form
 * AIT-<CATEGORY>-000001, using one database sequence per category.
 */
class ItemCodeGenerator
{
    public function __construct(
        protected readonly IdSequenceService $idSequenceService
    ) {}

    public function generate(InventoryCategory $category): string
    {
        $categoryCode = strtoupper(trim((string) $category->code));

        if ($categoryCode === '') {
            throw new InvalidArgumentException('The category must have a code before items can be created.');
        }

        return $this->idSequenceService->nextWithDefinition(
            key: 'inventory_item:'.$categoryCode,
            definition: [
                'prefix' => 'AIT-'.$categoryCode,
                'padding' => 6,
                'yearly' => false,
            ]
        );
    }
}
