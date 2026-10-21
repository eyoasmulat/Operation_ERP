<?php

return [

    'statuses' => [
        'closed' => ['completed', 'cancelled'],
        'reason_required' => ['cancelled'],
        'notes_editable' => ['draft', 'scheduled', 'completed'],
    ],

    'participant_roles' => ['required', 'optional'],

    'action_item_statuses' => ['open', 'done', 'cancelled'],

    'action_item_terminal' => ['done', 'cancelled'],

    'attachments' => [
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
    ],

];
