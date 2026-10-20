<?php

use App\Models\Permission;
use App\Models\Role;

return [

    'models' => [
        'permission' => Permission::class,
        'role' => Role::class,
    ],

    'register_permission_check_method' => false,
];
