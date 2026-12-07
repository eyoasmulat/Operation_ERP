<?php

namespace App\Services\Inventory\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(
        string $message = 'Insufficient stock available to complete this movement.',
        public readonly ?string $itemSku = null,
        public readonly ?string $warehouseCode = null,
        public readonly ?string $requestedQty = null,
        public readonly ?string $availableQty = null,
        int $code = 422
    ) {
        parent::__construct($message, $code);
    }
}
