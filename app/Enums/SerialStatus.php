<?php

namespace App\Enums;

enum SerialStatus: string
{
    case InStock = 'in_stock';
    case Issued = 'issued';
    case Assigned = 'assigned';
    case Disposed = 'disposed';
}
