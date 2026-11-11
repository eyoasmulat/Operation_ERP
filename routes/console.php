<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:dispatch-follow-ups')->hourly();
Schedule::command('crm:dispatch-checklist-reminders')->dailyAt('07:00');
Schedule::command('tasks:generate-recurring')->dailyAt('01:00');
Schedule::command('tickets:check-sla')->everyFifteenMinutes();
Schedule::command('workflow:process-escalations')->hourly();
Schedule::command('notifications:dispatch-reminders')->everyFifteenMinutes();
Schedule::command('audit:evaluate-alerts')->everyFiveMinutes();
Schedule::command('exports:prune --hours=24')->daily();
