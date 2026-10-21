<?php

namespace App\Enums;

enum ActivityStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
