export type Option = { value: string; label: string };

export type GoalRow = {
    id: number;
    type: 'employee' | 'team';
    title: string;
    description: string | null;
    measure_type: 'numeric' | 'percentage' | 'boolean' | 'milestone';
    unit: string | null;
    baseline: string | null;
    target_value: string | null;
    current_value: string | null;
    progress_percent: number | null;
    weight: number | null;
    deadline: string | null;
    status: string;
    overdue: boolean;
};

export type Ratings = Record<string, { rating: number | null; comment: string | null }>;

export type Criterion = { id: number; name: string; description: string | null };

export type ReviewDetail = {
    id: number;
    title: string;
    status: string;
    legacy: boolean;
    period_start: string | null;
    period_end: string | null;
    due_date: string | null;
    stage_due: string | null;
    overdue: boolean;
    cycle: { id: number; name: string } | null;
    employee: { id: number; name: string; number: string; job_title: string | null; unit: string | null; deleted: boolean };
    reviewer: { id: number; name: string } | null;
    approver: { id: number; name: string } | null;
    viewer: { is_employee: boolean; is_reviewer: boolean; is_approver: boolean };
    can: Record<
        'start' | 'update' | 'assess_self' | 'submit_manager' | 'approve' | 'release' | 'amend' | 'acknowledge' | 'cancel' | 'reassign' | 'manage_evidence' | 'manage_goals',
        boolean
    >;
    criteria: { self: Criterion[]; manager: Criterion[] };
    self: { ratings: Ratings; summary: string | null; submitted_at: string | null; required: boolean };
    manager: {
        ratings: Ratings;
        overall_rating: number | null;
        overall_label: string | null;
        summary: string | null;
        comments: string | null;
        considerations: Record<string, string>;
        submitted_at: string | null;
        return_reason: string | null;
    } | null;
    goals: GoalRow[];
    pending_goals: GoalRow[];
    evidence: {
        id: number;
        source_type: string;
        source_label: string;
        goal_id: number | null;
        note: string | null;
        snapshot: { title: string; completed_on: string | null; context: Record<string, unknown> };
    }[];
    colleagues: Option[];
    feedback: { id: number; kind: string; visibility: string; body: string; giver: string | null; at: string | null }[];
    feedback_requests: { id: number; from: string | null; status: string; due_date: string | null }[];
    development: {
        plan: { id: number; title: string; status: string; summary: string | null; items: { id: number; area: string; action: string; item_type: string; target_date: string | null; status: string }[] } | null;
        recommendations: { id: number; title: string; provider: string | null; priority: string; status: string; rationale: string | null }[];
    };
    history: { id: number; from: string | null; to: string; at: string | null; by: string | null; reason: string | null }[];
    snapshots: { version: number; event: string; at: string | null }[];
    acknowledged_at: string | null;
    acknowledgement_comment: string | null;
    config: { rating_labels: Record<string, string>; consideration_factors: Record<string, string>; min_consideration_chars: number };
};
