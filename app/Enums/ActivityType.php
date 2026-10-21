<?php

namespace App\Enums;

enum ActivityType: string
{
    case Task = 'task';
    case Call = 'call';
    case Meeting = 'meeting';
    case FollowUp = 'follow_up';
}
