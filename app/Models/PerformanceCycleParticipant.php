<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['performance_cycle_id', 'organizational_unit_id', 'employee_profile_id'])]
class PerformanceCycleParticipant extends Model {}
