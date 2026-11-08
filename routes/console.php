<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:dispatch-follow-ups')->hourly();
Schedule::command('workflow:process-escalations')->hourly();
Schedule::command('exports:prune --hours=24')->daily();
