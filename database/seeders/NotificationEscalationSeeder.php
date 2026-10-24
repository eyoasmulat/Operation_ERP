<?php

namespace Database\Seeders;

use App\Models\NotificationEscalationRule;
use App\Models\Role;
use Illuminate\Database\Seeder;

class NotificationEscalationSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Role::query()->where('name', 'Administrator')->first()
            ?? Role::query()->orderBy('id')->first();

        if ($admin === null) {
            return;
        }

        $defaults = [
            ['event_key' => 'task.overdue', 'severity' => 'high', 'delay_hours' => 48, 'level' => 1],
            ['event_key' => 'ticket.critical', 'severity' => 'critical', 'delay_hours' => 24, 'level' => 1],
            ['event_key' => 'project.at_risk', 'severity' => 'high', 'delay_hours' => 72, 'level' => 1],
        ];

        foreach ($defaults as $row) {
            NotificationEscalationRule::query()->firstOrCreate(
                [
                    'event_key' => $row['event_key'],
                    'level' => $row['level'],
                    'recipient_type' => 'role',
                    'recipient_id' => $admin->id,
                ],
                [
                    'severity' => $row['severity'],
                    'delay_hours' => $row['delay_hours'],
                    'is_active' => true,
                ],
            );
        }
    }
}
