<?php

return [

    /*
    | Chat file attachments. Files live on a PRIVATE disk (never "public") and are only served through
    | ChatAttachmentController, which checks ChatAccess::canView() on every request.
    | The type list mirrors config/tasks.php. Nothing a browser can execute (html, svg, js) belongs here.
    */
    'attachments' => [
        'disk' => 'local',
        'max_kb' => 5120,
        'max_files' => 5,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
    ],

    /*
    | Group conversations. Anyone with chat.send can create one; only its creator adds or removes people.
    | max_members counts the creator. New members only see messages sent after they joined.
    */
    'groups' => [
        'max_members' => 50,
        'name_max' => 120,
    ],

    'search' => [
        'limit' => 30,
    ],

];
