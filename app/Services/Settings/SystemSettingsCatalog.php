<?php

namespace App\Services\Settings;

use App\Enums\SettingType;
use DateTimeZone;
use Illuminate\Support\Str;

final class SystemSettingsCatalog
{
    /** Upload types the company may allow. Anything executable or scriptable (php, html, svg, js...) is deliberately absent. */
    public const UPLOAD_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'];

    private const ENTITY_LABELS = [
        'employee' => 'Employee',
        'project' => 'Project',
        'task' => 'Task',
        'ticket' => 'Ticket',
        'weekly_plan' => 'Weekly plan',
        'weekly_plan_report' => 'Weekly plan report',
        'meeting' => 'Meeting',
        'crm_lead' => 'CRM lead',
        'crm_organization' => 'CRM organization',
        'crm_contact' => 'CRM contact',
        'crm_customer' => 'CRM customer',
        'crm_opportunity' => 'CRM opportunity',
        'crm_activity' => 'CRM activity',
        'crm_ticket' => 'CRM client ticket',
    ];

    public static function register(SettingsRegistry $registry): void
    {
        self::general($registry);
        self::security($registry);
        self::numbering($registry);
        self::uploads($registry);
        self::documents($registry);
        self::tasks($registry);
        self::projects($registry);
        self::tickets($registry);
        self::weeklyPlans($registry);
        self::leave($registry);
        self::performance($registry);
        self::crm($registry);
        self::reminders($registry);
    }

    private static function general(SettingsRegistry $r): void
    {
        $r->group('general', 'General', 'Company identity, calendar and outgoing email.', 'Company');

        $zones = array_map(fn (string $zone): array => ['value' => $zone, 'label' => $zone], DateTimeZone::listIdentifiers());

        $days = [
            ['value' => 1, 'label' => 'Monday'],
            ['value' => 2, 'label' => 'Tuesday'],
            ['value' => 3, 'label' => 'Wednesday'],
            ['value' => 4, 'label' => 'Thursday'],
            ['value' => 5, 'label' => 'Friday'],
            ['value' => 6, 'label' => 'Saturday'],
            ['value' => 7, 'label' => 'Sunday'],
        ];

        self::add($r, 'general', 'company.name', 'Company name', SettingType::String, 'app.name', [
            'description' => 'Shown in the browser title and in account invitation emails.',
            'maxLength' => 100,
            'pattern' => '/^\S.{1,99}$/u',
            'patternMessage' => 'Use between 2 and 100 characters.',
        ]);

        self::add($r, 'general', 'company.timezone', 'Company time zone', SettingType::Select, 'hr.timezone', [
            'description' => 'Decides what "today" means for attendance, leave, due dates and reminders.',
            'options' => $zones,
        ]);

        self::add($r, 'general', 'company.working_days', 'Working days', SettingType::MultiSelect, 'hr.working_days', [
            'description' => 'Leave and attendance skip every other day. Public holidays are managed under Leave > Company holidays.',
            'options' => $days,
        ]);

        self::add($r, 'general', 'mail.from_name', 'Email sender name', SettingType::String, 'mail.from.name', [
            'description' => 'The name recipients see on emails sent by the system.',
            'maxLength' => 100,
        ]);

        self::add($r, 'general', 'mail.from_address', 'Email sender address', SettingType::Email, 'mail.from.address', [
            'description' => 'Must belong to a domain your mail service is allowed to send from, or messages will be rejected as spam.',
            'sensitive' => true,
        ]);

        // Employee Reports To assignment mode.
        self::add($r, 'general', 'employees.reporting_manager_mode', 'Employee Reports To', SettingType::Select, 'employees.reporting_manager_mode', [
            'description' => 'Manual: administrators select the reporting manager. Automatic: the employee reports to their organizational unit lead.',
            'options' => [
                ['value' => 'manual', 'label' => 'Manual'],
                ['value' => 'automatic', 'label' => 'Automatic (Unit Lead)'],
            ],
            'default' => 'manual',
        ]);
    }

    private static function security(SettingsRegistry $r): void
    {
        $r->group('security', 'Sign-in & sessions', 'Password rules, session length and brute-force protection.', 'Security');

        self::add($r, 'security', 'security.password_min_length', 'Minimum password length', SettingType::Integer, 'authorization.password_min_length', [
            'description' => 'Applies to new passwords and resets. Existing passwords keep working until they are changed.',
            'min' => 8, 'max' => 64, 'unit' => 'characters',
        ]);

        self::add($r, 'security', 'security.session_lifetime', 'Idle session timeout', SettingType::Integer, 'session.lifetime', [
            'description' => 'People are signed out after this long without activity.',
            'min' => 5, 'max' => 1440, 'unit' => 'minutes',
            'hint' => 'Shorter is safer on shared computers. 1440 minutes is one day.',
            'sensitive' => true,
        ]);

        self::add($r, 'security', 'security.login_max_attempts', 'Failed sign-ins before lockout', SettingType::Integer, 'authorization.login_max_attempts', [
            'description' => 'Per email address and device, within the lockout window.',
            'min' => 3, 'max' => 20, 'unit' => 'attempts',
        ]);

        self::add($r, 'security', 'security.login_lockout_seconds', 'Lockout window', SettingType::Integer, 'authorization.login_lockout_seconds', [
            'description' => 'How long sign-in is blocked after too many failures.',
            'min' => 30, 'max' => 86400, 'unit' => 'seconds',
        ]);
    }

    private static function numbering(SettingsRegistry $r): void
    {
        $r->group('numbering', 'Reference numbers', 'The format of generated numbers such as PRJ-2026-0001. Numbers already issued never change.', 'Documents & numbering');

        foreach (array_keys((array) config('id_sequences', [])) as $entity) {
            $label = self::ENTITY_LABELS[$entity] ?? Str::headline($entity);

            self::add($r, 'numbering', "numbering.{$entity}.prefix", "{$label} prefix", SettingType::String, "id_sequences.{$entity}.prefix", [
                'maxLength' => 10,
                'pattern' => '/^[A-Z][A-Z0-9]{1,9}$/',
                'patternMessage' => 'Use 2 to 10 capital letters or digits, starting with a letter.',
            ]);

            self::add($r, 'numbering', "numbering.{$entity}.padding", "{$label} digits", SettingType::Integer, "id_sequences.{$entity}.padding", [
                'min' => 3, 'max' => 8,
            ]);

            self::add($r, 'numbering', "numbering.{$entity}.yearly", "{$label} restarts each year", SettingType::Boolean, "id_sequences.{$entity}.yearly", []);
        }
    }

    private static function uploads(SettingsRegistry $r): void
    {
        $r->group('uploads', 'File uploads', 'Maximum size and allowed file types for each kind of upload. Files are always stored privately and checked on download.', 'Documents & numbering');

        $options = array_map(fn (string $ext): array => ['value' => $ext, 'label' => '.'.$ext], self::UPLOAD_EXTENSIONS);

        $modules = [
            'leave' => ['Leave attachments', 'hr.leave.attachment_max_kb', 'hr.leave.attachment_mimes'],
            'employee_documents' => ['Employment documents', 'hr.documents.max_kb', 'hr.documents.mimes'],
            'project_documents' => ['Project documents', 'projects.documents.max_kb', 'projects.documents.mimes'],
            'task_attachments' => ['Task attachments', 'tasks.attachments.max_kb', 'tasks.attachments.mimes'],
            'weekly_evidence' => ['Weekly deliverable evidence', 'weekly_plans.evidence.max_kb', 'weekly_plans.evidence.mimes'],
            'meeting_attachments' => ['Meeting attachments', 'meetings.attachments.max_kb', 'meetings.attachments.mimes'],
            'business_documents' => ['Business documents', 'documents.upload.max_kb', 'documents.upload.mimes'],
            'customer_documents' => ['Customer documents', 'crm.documents.max_kb', 'crm.documents.mimes'],
        ];

        foreach ($modules as $key => [$label, $sizePath, $typesPath]) {
            self::add($r, 'uploads', "uploads.{$key}.max_kb", "{$label}: maximum size", SettingType::Integer, $sizePath, [
                'min' => 100, 'max' => 51200, 'unit' => 'KB',
            ]);

            self::add($r, 'uploads', "uploads.{$key}.types", "{$label}: allowed types", SettingType::MultiSelect, $typesPath, [
                'options' => $options,
            ]);
        }
    }

    private static function documents(SettingsRegistry $r): void
    {
        $r->group('documents', 'Business documents', 'How controlled documents are numbered and approved. The number and the downloaded file name both use the company code. Numbers already issued never change.', 'Documents & numbering');

        self::add($r, 'documents', 'documents.numbering.pattern', 'Document number pattern', SettingType::String, 'documents.numbering.pattern', [
            'description' => 'Tokens: {COMPANY} {TYPE} {YYYY} {YY} {MM} {SEQ}. Example: {COMPANY}-{TYPE}-{YYYY}{MM}-{SEQ} gives AIT-SOP-202610-0007.',
            'maxLength' => 60,
            'pattern' => '/^[A-Za-z0-9{}._-]+$/',
            'patternMessage' => 'Use letters, digits, dash, dot, underscore and the tokens only.',
        ]);

        self::add($r, 'documents', 'documents.numbering.company_code', 'Company code in numbers and file names', SettingType::String, 'documents.numbering.company_code', [
            'description' => 'Type AUTO to use the company name (Settings > General): "AIT Technology" becomes AIT. Or type your own short code.',
            'maxLength' => 10,
            'pattern' => '/^[A-Za-z0-9]{1,10}$/',
            'patternMessage' => 'Use 1 to 10 letters or digits.',
        ]);

        self::add($r, 'documents', 'documents.numbering.padding', 'Digits in the sequence', SettingType::Integer, 'documents.numbering.padding', [
            'min' => 2, 'max' => 8,
        ]);

        self::add($r, 'documents', 'documents.numbering.reset', 'Sequence starts again', SettingType::Select, 'documents.numbering.reset', [
            'options' => [
                ['value' => 'monthly', 'label' => 'Every month'],
                ['value' => 'yearly', 'label' => 'Every year'],
                ['value' => 'never', 'label' => 'Never'],
            ],
        ]);

        self::add($r, 'documents', 'documents.allow_self_approval', 'Uploader may approve their own document', SettingType::Boolean, 'documents.allow_self_approval', [
            'description' => 'Off: someone else must approve the version you uploaded.',
        ]);

        self::add($r, 'documents', 'documents.review_months', 'Default review interval after approval', SettingType::Integer, 'documents.reminders.default_review_months', [
            'description' => '0 = no automatic review date. Otherwise an approved document without a review date gets one this many months ahead.',
            'min' => 0, 'max' => 60, 'unit' => 'months',
        ]);

        self::add($r, 'documents', 'documents.expiry_days', 'Expiry warning', SettingType::Integer, 'documents.reminders.expiry_days', [
            'description' => 'Owners are warned this many days before a document expires, then daily until it is renewed or archived.',
            'min' => 1, 'max' => 365, 'unit' => 'days',
        ]);

        self::add($r, 'documents', 'documents.review_days', 'Review reminder', SettingType::Integer, 'documents.reminders.review_days', [
            'description' => 'Owners are reminded this many days before a document is due for review.',
            'min' => 1, 'max' => 365, 'unit' => 'days',
        ]);
    }

    private static function tasks(SettingsRegistry $r): void
    {
        $r->group('tasks', 'Tasks & deadlines', 'How strictly tasks, reviews and deadlines are enforced.', 'Operational rules');

        self::add($r, 'tasks', 'tasks.due_soon_days', 'Due-soon window', SettingType::Integer, ['tasks.due_soon_days', 'notifications.reminders.task_due_soon_days'], [
            'description' => 'A task counts as "due soon" and triggers a reminder this many days before its deadline.',
            'min' => 1, 'max' => 30, 'unit' => 'days',
        ]);

        self::flag($r, 'tasks', 'tasks.require_delay_reason_when_late', 'Require a reason when work is late', 'tasks.require_delay_reason_when_late',
            'Submitting or completing a task after its deadline needs a written delay reason.');

        self::flag($r, 'tasks', 'tasks.reopen_requires_reason', 'Require a reason to reopen a task', 'tasks.reopen_requires_reason',
            'Moving a finished task back to an open status needs a written reason.');

        self::flag($r, 'tasks', 'tasks.require_reviewer_to_submit', 'Require a reviewer before submitting', 'tasks.review.require_reviewer_to_submit',
            'A task cannot be submitted for review until a reviewer is assigned.');

        self::flag($r, 'tasks', 'tasks.block_complete_with_open_subtasks', 'Block completion while subtasks are open', 'tasks.subtasks.block_complete_with_open_subtasks',
            'A parent task cannot be completed until every subtask is completed or cancelled.');

        self::add($r, 'tasks', 'tasks.subtask_max_depth', 'Subtask nesting depth', SettingType::Integer, 'tasks.subtasks.max_depth', [
            'description' => 'Levels of nesting including the top-level task. 3 means task, subtask, sub-subtask.',
            'min' => 1, 'max' => 6, 'unit' => 'levels',
        ]);
    }

    private static function projects(SettingsRegistry $r): void
    {
        $r->group('projects', 'Projects', 'Completion checks and approval rules for projects.', 'Operational rules');

        self::flag($r, 'projects', 'projects.require_closed_tasks_to_complete', 'Require all tasks closed to complete a project', 'tasks.require_closed_tasks_to_complete_project',
            'A project cannot be completed while any of its tasks is still open.');

        self::flag($r, 'projects', 'projects.require_closed_milestones_to_complete', 'Require all milestones closed to complete a project', 'projects.require_closed_milestones_to_complete',
            'A project cannot be completed while a milestone is still open.');

        self::flag($r, 'projects', 'projects.require_accepted_deliverables_to_complete', 'Require accepted deliverables to complete a project', 'projects.require_accepted_deliverables_to_complete',
            'Pending or delivered-but-unaccepted deliverables block completion.');

        self::flag($r, 'projects', 'projects.block_milestone_complete_with_open_tasks', 'Block milestone completion while linked tasks are open', 'projects.milestones.block_complete_with_open_tasks',
            'A milestone cannot be marked complete while tasks linked to it remain open.');

        self::flag($r, 'projects', 'projects.auto_complete_milestones', 'Complete milestones automatically', 'projects.milestones.auto_complete_when_linked_tasks_closed',
            'When the last linked task closes, the milestone is marked completed.');

        self::flag($r, 'projects', 'projects.allow_scope_self_approval', 'Let people approve their own scope changes', 'projects.scope_changes.allow_self_approval',
            'Removes the separation of duties on scope changes. Leave off unless the team is too small to have a second approver.', sensitive: true);
    }

    private static function tickets(SettingsRegistry $r): void
    {
        $r->group('tickets', 'Tickets', 'How tickets interact with tasks.', 'Operational rules');

        self::flag($r, 'tickets', 'tickets.blocker_sync_task_status', 'Blocker tickets block their linked task', 'tickets.blocker_sync_task_status',
            'An open blocker ticket marks its task as blocked, and the task resumes when the last blocker is resolved.');
    }

    private static function weeklyPlans(SettingsRegistry $r): void
    {
        $r->group('weekly_plans', 'Weekly planning', 'Evidence, amendment and capacity rules for weekly plans.', 'Operational rules');

        self::flag($r, 'weekly_plans', 'weekly_plans.mid_week_amendments', 'Allow commitments to be added mid-week', 'weekly_plans.mid_week_amendments',
            'Commitments can be added to an active plan, with an amendment note.');

        self::flag($r, 'weekly_plans', 'weekly_plans.check_in', 'Allow mid-week progress check-ins', 'weekly_plans.check_in',
            'People can record a percentage and a note without fully submitting.');

        self::flag($r, 'weekly_plans', 'weekly_plans.require_submission_notes', 'Require a note on every submission', 'weekly_plans.evidence.require_submission_notes',
            'Submitting a commitment needs a short note, even when no file is required.');

        self::flag($r, 'weekly_plans', 'weekly_plans.require_evidence_acknowledged', 'Require reviewers to acknowledge evidence', 'weekly_plans.evidence.require_evidence_acknowledged_on_approve',
            'A reviewer must confirm the evidence was reviewed before approving.');

        self::flag($r, 'weekly_plans', 'weekly_plans.block_approve_while_task_open', 'Block approval while the linked task is open', 'weekly_plans.task_link.block_approve_while_task_open',
            'A commitment cannot be approved while the task it is linked to is still open.');

        self::flag($r, 'weekly_plans', 'weekly_plans.warn_over_capacity', 'Warn when a plan exceeds capacity', 'weekly_plans.capacity.warn_on_plan_submit_when_over',
            'Shown when a plan is submitted and someone is planned for more hours than their capacity.');

        self::flag($r, 'weekly_plans', 'weekly_plans.block_over_capacity', 'Block plans that exceed capacity', 'weekly_plans.capacity.hard_block_on_plan_submit_when_over',
            'Refuses submission instead of only warning.');
    }

    private static function leave(SettingsRegistry $r): void
    {
        $r->group('leave', 'Leave', 'Limits on when and how long leave can be requested.', 'Operational rules');

        self::add($r, 'leave', 'leave.max_backdate_days', 'How far back leave can be requested', SettingType::Integer, 'hr.leave.max_backdate_days', [
            'description' => 'Requests starting earlier than this many days ago are refused.',
            'min' => 0, 'max' => 90, 'unit' => 'days',
        ]);

        self::add($r, 'leave', 'leave.max_request_days', 'Longest single leave request', SettingType::Integer, 'hr.leave.max_request_days', [
            'min' => 1, 'max' => 366, 'unit' => 'days',
        ]);
    }

    /** ISO currencies a company can offer. Kept short on purpose; extend here when a market needs another. */
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'ETB', 'KES', 'AED', 'SAR', 'CNY', 'INR', 'ZAR', 'CAD', 'AUD', 'CHF', 'JPY'];

    private static function performance(SettingsRegistry $r): void
    {
        $r->group('performance', 'Performance reviews', 'Scale labels, considerations, goal weights and distribution rules.', 'Operational rules');

        for ($i = 1; $i <= 5; $i++) {
            self::add($r, 'performance', "performance.rating_label_{$i}", "Rating scale {$i} label", SettingType::String, "performance.rating_labels.{$i}", [
                'maxLength' => 100,
            ]);
        }

        $factors = [
            'agreed_targets' => 'Agreed targets factor label',
            'complexity' => 'Work complexity factor label',
            'quality' => 'Quality factor label',
            'scope_changes' => 'Scope changes factor label',
            'context' => 'Context factor label',
        ];

        foreach ($factors as $factorKey => $factorLabel) {
            self::add($r, 'performance', "performance.factor_{$factorKey}", $factorLabel, SettingType::String, "performance.consideration_factors.{$factorKey}", [
                'maxLength' => 255,
            ]);
        }

        self::add($r, 'performance', 'performance.min_consideration_chars', 'Minimum consideration characters', SettingType::Integer, 'performance.min_consideration_chars', [
            'description' => 'Minimum characters required for each manager consideration factor.',
            'min' => 0, 'max' => 500, 'unit' => 'characters',
        ]);

        self::add($r, 'performance', 'performance.goal_weight_limit', 'Goal weight limit', SettingType::Integer, 'performance.goal_weight_limit', [
            'description' => 'Maximum total weight of goals inside one performance review cycle.',
            'min' => 10, 'max' => 200, 'unit' => '%',
        ]);

        self::add($r, 'performance', 'performance.min_distribution_group', 'Minimum reviews for distribution display', SettingType::Integer, 'performance.min_distribution_group', [
            'description' => 'Rating distributions are hidden for groups smaller than this to protect anonymity.',
            'min' => 1, 'max' => 50, 'unit' => 'reviews',
        ]);

        self::flag($r, 'performance', 'performance.anonymous_peer_feedback', 'Anonymous peer feedback', 'performance.anonymous_peer_feedback',
            'Requested peer feedback hides the giver identity from the employee.');

        $evidenceOptions = [
            ['value' => 'task', 'label' => 'Task'],
            ['value' => 'project_deliverable', 'label' => 'Project deliverable'],
            ['value' => 'weekly_commitment', 'label' => 'Weekly commitment'],
            ['value' => 'ticket', 'label' => 'Ticket'],
            ['value' => 'training_record', 'label' => 'Training record'],
        ];

        self::add($r, 'performance', 'performance.evidence_sources', 'Allowed evidence sources', SettingType::MultiSelect, 'performance.evidence_sources', [
            'description' => 'Types of completed work that can be attached as review evidence.',
            'options' => $evidenceOptions,
        ]);
    }

    private static function crm(SettingsRegistry $r): void
    {
        $r->group('crm', 'CRM', 'Currencies used on opportunities and operational thresholds.', 'Operational rules');

        $options = array_map(fn (string $code): array => ['value' => $code, 'label' => $code], self::CURRENCIES);

        self::add($r, 'crm', 'crm.currencies', 'Currencies offered', SettingType::MultiSelect, 'crm.currencies', [
            'description' => 'The currencies people can choose on opportunities. Opportunities already saved in a removed currency keep it.',
            'options' => $options,
        ]);

        self::add($r, 'crm', 'crm.default_currency', 'Default currency', SettingType::Select, 'crm.default_currency', [
            'description' => 'Preselected on new opportunities and used when a lead is converted without an amount currency. Must be one of the currencies offered.',
            'options' => $options,
        ]);

        self::add($r, 'crm', 'crm.lead_first_response_target_minutes', 'Lead first-response target', SettingType::Integer, 'crm.sla.first_response_target_minutes', [
            'description' => 'Target time in minutes for human first response to an inbound lead.',
            'min' => 5, 'max' => 10080, 'unit' => 'minutes',
        ]);

        self::add($r, 'crm', 'crm.follow_up_default_due_days', 'Follow-up default due days', SettingType::Integer, 'crm.sla.follow_up_default_due_days', [
            'description' => 'Default days until a follow-up activity falls due.',
            'min' => 1, 'max' => 90, 'unit' => 'days',
        ]);

        self::add($r, 'crm', 'crm.stale_lead_threshold_days', 'Stale lead inactivity threshold', SettingType::Integer, 'crm.sla.stale_lead_threshold_days', [
            'description' => 'A lead without contact for this many days is flagged as stale.',
            'min' => 1, 'max' => 365, 'unit' => 'days',
        ]);

        $qualificationFields = [
            ['value' => 'first_name', 'label' => 'First name'],
            ['value' => 'last_name', 'label' => 'Last name'],
            ['value' => 'company_name', 'label' => 'Company name'],
            ['value' => 'email', 'label' => 'Email'],
            ['value' => 'phone', 'label' => 'Phone'],
            ['value' => 'job_title', 'label' => 'Job title'],
        ];

        self::add($r, 'crm', 'crm.qualification_required_fields', 'Lead qualification required fields', SettingType::MultiSelect, 'crm.qualification_required_fields', [
            'description' => 'Fields that must be filled before a lead can be marked qualified or converted.',
            'options' => $qualificationFields,
        ]);

        self::add($r, 'crm', 'crm.score_hot_threshold', 'Lead hot score threshold', SettingType::Integer, 'crm.scoring.score_hot_threshold', [
            'description' => 'Numerical score at or above which a lead is considered hot.',
            'min' => 1, 'max' => 100,
        ]);

        self::add($r, 'crm', 'crm.score_warm_threshold', 'Lead warm score threshold', SettingType::Integer, 'crm.scoring.score_warm_threshold', [
            'description' => 'Numerical score at or above which a lead is considered warm.',
            'min' => 1, 'max' => 100,
        ]);

        $autoQualifySignals = [
            ['value' => 'qualification', 'label' => 'Qualification progress threshold'],
            ['value' => 'call_interested', 'label' => 'Interested activity outcome'],
        ];

        self::add($r, 'crm', 'crm.auto_qualify_signals', 'Auto-qualification signals', SettingType::MultiSelect, 'crm.scoring.auto_qualify_signals', [
            'description' => 'Signals that can trigger automatic lead promotion to qualified status.',
            'options' => $autoQualifySignals,
        ]);

        self::add($r, 'crm', 'crm.auto_qualify_min_progress', 'Auto-qualification minimum progress', SettingType::Integer, 'crm.scoring.auto_qualify_min_progress', [
            'description' => 'Minimum qualification progress percentage required to auto-qualify.',
            'min' => 1, 'max' => 100, 'unit' => '%',
        ]);

        self::add($r, 'crm', 'crm.assignment_enabled', 'Automated lead assignment enabled', SettingType::Boolean, 'crm.assignment.enabled', [
            'description' => 'Whether inbound unassigned leads are automatically assigned to sales agents.',
        ]);

        $assignmentStrategies = [
            ['value' => 'round_robin', 'label' => 'Round robin'],
            ['value' => 'load_balanced', 'label' => 'Load balanced'],
        ];

        self::add($r, 'crm', 'crm.assignment_strategy', 'Lead assignment strategy', SettingType::Select, 'crm.assignment.strategy', [
            'description' => 'Strategy used to select the next assignee for active leads.',
            'options' => $assignmentStrategies,
        ]);

        self::add($r, 'crm', 'crm.assignment_max_active_leads', 'Max active leads per owner', SettingType::Integer, 'crm.assignment.max_active_leads', [
            'description' => 'Maximum concurrent non-terminal leads an assignee can carry before being skipped.',
            'min' => 1, 'max' => 1000,
        ]);
        self::add($r, 'crm', 'crm.meeting_min_advance_hours', 'CRM meeting minimum advance notice', SettingType::Integer, 'crm.meeting_min_advance_hours', [
            'description' => 'Minimum number of hours in advance a CRM meeting must be scheduled.',
            'min' => 0, 'max' => 168, 'unit' => 'hours',
        ]);
    }

    private static function reminders(SettingsRegistry $r): void
    {
        $r->group('reminders', 'Reminder timing', 'When the system reminds and escalates. Which events notify whom is under Notifications.', 'Automation');

        self::add($r, 'reminders', 'reminders.meeting_within_hours', 'Meeting reminder lead time', SettingType::Integer, 'notifications.reminders.meeting_within_hours', [
            'description' => 'Participants are reminded this long before a meeting starts.',
            'min' => 1, 'max' => 168, 'unit' => 'hours',
        ]);

        self::add($r, 'reminders', 'reminders.action_item_due_soon_days', 'Meeting action item reminder', SettingType::Integer, 'notifications.reminders.action_item_due_soon_days', [
            'description' => 'Owners are reminded this many days before an action item is due.',
            'min' => 1, 'max' => 30, 'unit' => 'days',
        ]);

        self::add($r, 'reminders', 'reminders.document_expiry_days', 'Document and training expiry notice', SettingType::Integer, 'notifications.reminders.document_expiry_days', [
            'description' => 'Warn this many days before a document or training record expires.',
            'min' => 1, 'max' => 365, 'unit' => 'days',
        ]);

        self::add($r, 'reminders', 'reminders.crm_lead_hours', 'CRM follow-up reminder lead time', SettingType::Integer, 'crm.reminders.lead_hours', [
            'description' => 'Notify the assignee this many hours before a follow-up is due. 0 reminds when it falls due.',
            'min' => 0, 'max' => 72, 'unit' => 'hours',
        ]);

        self::add($r, 'reminders', 'reminders.crm_channels', 'CRM follow-up channels', SettingType::MultiSelect, 'crm.reminders.channels', [
            'description' => 'How follow-up reminders reach people. Email needs working mail delivery (see System status).',
            'options' => [
                ['value' => 'database', 'label' => 'In-app'],
                ['value' => 'mail', 'label' => 'Email'],
            ],
        ]);

        self::add($r, 'reminders', 'reminders.crm_escalate_after_hours', 'CRM follow-up escalation', SettingType::Integer, 'crm.reminders.escalate_after_hours', [
            'description' => 'Escalate to the record owner when a follow-up is still open this long after it was due.',
            'min' => 1, 'max' => 240, 'unit' => 'hours',
        ]);
    }

    /**
     * @param  string|list<string>  $paths
     * @param  array<string, mixed>  $extra  Any remaining SettingDefinition argument.
     */
    private static function add(SettingsRegistry $r, string $group, string $key, string $label, SettingType $type, string|array $paths, array $extra = []): void
    {
        $paths = (array) $paths;

        // Spread one array of named arguments: PHP does not allow ...$extra after separate named arguments.
        $r->define(new SettingDefinition(...[
            'key' => $key,
            'group' => $group,
            'label' => $label,
            'type' => $type,
            'paths' => $paths,
            'default' => config($paths[0]),
            ...$extra,
        ]));
    }

    private static function flag(SettingsRegistry $r, string $group, string $key, string $label, string $path, string $description, bool $sensitive = false): void
    {
        self::add($r, $group, $key, $label, SettingType::Boolean, $path, [
            'description' => $description,
            'sensitive' => $sensitive,
        ]);
    }
}
