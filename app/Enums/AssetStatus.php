<?php

namespace App\Enums;

enum AssetStatus: string
{
    case Received = 'received';
    case Available = 'available';
    case Assigned = 'assigned';
    case UnderMaintenance = 'under_maintenance';
    case Lost = 'lost';
    case Damaged = 'damaged';
    case Retired = 'retired';
    case Disposed = 'disposed';
}
