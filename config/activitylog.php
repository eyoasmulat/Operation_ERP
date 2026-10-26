<?php

use App\Models\AuditLog;

return [

    'enabled' => env('ACTIVITY_LOGGER_ENABLED', true),

    'clean_after_days' => 0, // audit entries are immutable and never pruned

    'default_log_name' => 'default',

    'default_auth_driver' => null,

    'subject_returns_soft_deleted_models' => false,

    // Route every activity() / LogsActivity write through our immutable, redacting model.
    'activity_model' => AuditLog::class,

    'table_name' => env('ACTIVITY_LOGGER_TABLE_NAME', 'activity_log'),

    'database_connection' => env('ACTIVITY_LOGGER_DB_CONNECTION'),
];
