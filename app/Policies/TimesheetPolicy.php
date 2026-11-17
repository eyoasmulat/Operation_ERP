<?php

namespace App\Policies;

use App\Models\Timesheet;
use App\Models\User;

class TimesheetPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('timesheets.view') || $actor->can('timesheets.view_all') || $actor->can('timesheets.approve') || $actor->can('tasks.view');
    }

    public function view(User $actor, Timesheet $timesheet): bool
    {
        if ($actor->can('timesheets.view_all')) {
            return true;
        }

        if ($timesheet->user_id === $actor->id) {
            return $actor->can('timesheets.view') || $actor->can('tasks.view');
        }

        if ($actor->can('timesheets.approve')) {
            return true;
        }

        return false;
    }

    public function create(User $actor): bool
    {
        return $actor->can('timesheets.create');
    }

    public function update(User $actor, Timesheet $timesheet): bool
    {
        if (! $timesheet->isEditable()) {
            return false;
        }

        if ($timesheet->user_id === $actor->id) {
            return $actor->can('timesheets.update') || $actor->can('timesheets.create');
        }

        return $actor->can('timesheets.view_all');
    }

    public function submit(User $actor, Timesheet $timesheet): bool
    {
        return $timesheet->isEditable() && $timesheet->user_id === $actor->id;
    }

    public function approve(User $actor, Timesheet $timesheet): bool
    {
        if (! $timesheet->isSubmitted()) {
            return false;
        }

        if ($timesheet->user_id === $actor->id && ! $actor->can('timesheets.manage_settings') && ! $actor->can('timesheets.view_all')) {
            return false;
        }

        return $actor->can('timesheets.approve') || $actor->can('timesheets.view_all');
    }
}
