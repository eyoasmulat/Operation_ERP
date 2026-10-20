<?php

namespace App\Exceptions;

use DomainException;

/** Attendance cannot proceed because the work schedule it depends on is missing or incomplete. */
class ScheduleNotConfiguredException extends DomainException {}
