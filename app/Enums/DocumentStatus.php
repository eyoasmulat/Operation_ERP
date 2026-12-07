<?php

namespace App\Enums;

enum DocumentStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case InTransit = 'in_transit';
    case PartiallyIssued = 'partially_issued';
    case Issued = 'issued';
    case Received = 'received';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Posted = 'posted';
    case Cancelled = 'cancelled';
}
