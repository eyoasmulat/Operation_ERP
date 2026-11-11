<?php

use App\Models\EmployeeProfile;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;

return [

    /*
    | Document numbers, e.g. AIT-SOP-202610-0007. Every part comes from Settings > Documents & numbering.
    | Tokens: {COMPANY} {TYPE} {YYYY} {YY} {MM} {SEQ}. {SEQ} is required, so numbers can never repeat.
    | A new document takes the pattern in force when it is created; issued numbers never change.
    */
    'numbering' => [
        'pattern' => env('DOCUMENT_NUMBER_PATTERN', '{COMPANY}-{TYPE}-{YYYY}{MM}-{SEQ}'),
        // AUTO = derived from the company name (Settings > General), e.g. "AIT Technology" gives AIT.
        'company_code' => env('DOCUMENT_COMPANY_CODE', 'AUTO'),
        'padding' => 4,
        // monthly | yearly | never: when {SEQ} starts again at 1.
        'reset' => 'monthly',
    ],

    // Private disk only. Executable and scriptable types (svg, html, js, php) are deliberately not allowed.
    'upload' => [
        'disk' => 'local',
        'directory' => 'controlled-documents',
        'max_kb' => 20480,
        'mimes' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'webp'],
    ],

    'statuses' => [
        'draft' => 'draft',
        'in_review' => 'in_review',
        'approved' => 'approved',
        'rejected' => 'rejected',
        // A new version of an approved document needs approval again.
        'new_version_resets_to' => 'draft',
        // Statuses in which the file, metadata and links may still be edited.
        'editable' => ['draft', 'rejected'],
    ],

    // Whether the person who uploaded the current version may also approve it.
    'allow_self_approval' => false,

    'confidentiality' => ['internal', 'confidential'],

    'reminders' => [
        // Days before expiry / review date that people are warned, then every day until handled.
        'expiry_days' => 30,
        'review_days' => 14,
        // Review date proposed for approved documents when no review date was given (months). 0 = none.
        'default_review_months' => 0,
    ],

    // Records a document may be linked to: alias => [model, permission needed to link to it].
    'linkable' => [
        'project' => [Project::class, 'projects.view'],
        'task' => [Task::class, 'tasks.view'],
        'ticket' => [Ticket::class, 'tickets.view'],
        'employee' => [EmployeeProfile::class, 'employees.view'],
    ],

];
