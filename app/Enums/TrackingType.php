<?php

namespace App\Enums;

enum TrackingType: string
{
    case None = 'none';
    case Batch = 'batch';
    case Serial = 'serial';
}
