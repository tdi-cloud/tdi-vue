/**
 * Types and display helpers shared by the global Submissions page and its parts.
 */

export interface Employee {
    name?: string;
    initials?: string;
    [key: string]: any;
}

export interface Participant {
    id: number;
    empcode: string;
    attendance: string;
    hours?: number | null;
    employee?: Employee | null;
    justification?: { id: number; file_path: string } | null;
}

export interface Batch {
    id: number;
    batch: string;
    hours?: number | string | null;
}

export interface Requirement {
    id: number;
    title: string;
    name: string;
    due_date: string;
}

export interface ProgramRef {
    id: number;
    program_code: string;
    title: string;
}

export interface Submission {
    id: number;
    participant_id: number;
    program_code: string;
    batch_id: number;
    requirement_id: number | null;
    document_title: string | null;
    status: string;
    file_path: string | null;
    notes: string | null;
    remarks: string | null;
    submitted_at: string | null;
    reviewed_at: string | null;
    reviewed_by: string | null;
    added_by: string | null;
    participant?: Participant | null;
    batch?: Batch | null;
    requirement?: Requirement | null;
    program?: ProgramRef | null;
}

export interface PaginatedSubmissions {
    data: Submission[];
    current_page: number;
    last_page: number;
    total: number;
    from: number;
    to: number;
    links: { url: string | null; label: string; active: boolean }[];
}

export type SubmissionStatus = 'Pending' | 'Approved' | 'Rejected';

export interface SubmissionStats {
    total: number;
    pending: number;
    approved: number;
    rejected: number;
}

/**
 * The overview panel (deferred `dashboard` prop). It follows the program,
 * requirement, region and search filters, never the status filter.
 */
export interface SubmissionsDashboard {
    /** approval_rate: Approved ÷ every submission in scope (0 when there are none). */
    totals: SubmissionStats & { approval_rate: number };
    attention: {
        pending: number;
        /** Submitted after the end of their due date, in any status. */
        late: number;
        /** Days the oldest Pending submission has waited since it was submitted; null when nothing is pending. */
        oldest_pending_days: number | null;
        oldest_pending_submitted_at: string | null;
    };
    /** Top five programs by pending submissions. */
    programs: { program_code: string; title: string; pending: number }[];
    regions: { name: string; pending: number; total: number }[];
    recently_reviewed: {
        id: number;
        participant_name: string;
        requirement_title: string;
        status: string;
        reviewer_name: string | null;
        reviewed_at: string | null;
    }[];
}

export const STATUSES: SubmissionStatus[] = ['Pending', 'Approved', 'Rejected'];

export const participantName = (s: Submission): string => s.participant?.employee?.name ?? s.participant?.empcode ?? '—';

/** Requirement title, or the stored title when it has no (or a deleted) requirement. */
export const docTitle = (s: Submission | null | undefined): string => s?.requirement?.title ?? s?.document_title ?? 'Other Document';

/** Submitted after the end of the due date (same rule as the dashboard's late count). */
export const isLate = (s: Submission): boolean => {
    if (!s.submitted_at || !s.requirement?.due_date) return false;
    const due = new Date(s.requirement.due_date);
    due.setHours(23, 59, 59, 999);
    return new Date(s.submitted_at) > due;
};

export const fileUrl = (s: Submission): string | null => (s.file_path ? `/storage/${s.file_path}` : null);

/** The stored file's name without the upload timestamp prefix, e.g. "treap.pdf". */
export const fileName = (s: Submission): string | null => s.file_path?.split('/').pop()?.replace(/^\d+_/, '') ?? null;

export const capitalize = (s: string): string => s.charAt(0).toUpperCase() + s.slice(1).toLowerCase();

export const formatDate = (d: string | null): string =>
    d ? new Date(d).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' }) : '—';

export const formatDateTime = (d: string | null): string =>
    d
        ? new Date(d).toLocaleString('en-US', {
              year: 'numeric',
              month: 'short',
              day: 'numeric',
              hour: 'numeric',
              minute: '2-digit',
          })
        : '—';

const RELATIVE_UNITS: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['week', 604_800],
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
];

const relativeFormat = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

/** "3 hours ago", "yesterday", "just now". */
export const relativeTime = (d: string | null): string => {
    if (!d) return '—';
    const seconds = (new Date(d).getTime() - Date.now()) / 1000;
    for (const [unit, size] of RELATIVE_UNITS) {
        if (Math.abs(seconds) >= size) return relativeFormat.format(Math.round(seconds / size), unit);
    }
    return 'just now';
};

/** Badge colors per submission status (amber / emerald / red), readable in both themes. */
export const statusBadgeClass = (status: string): string => {
    switch (status.toLowerCase()) {
        case 'approved':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/25';
        case 'rejected':
            return 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-400/25';
        default:
            return 'bg-amber-50 text-amber-800 ring-amber-600/25 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/25';
    }
};

/** The thin stripe on the left of a submission card. */
export const statusAccentClass = (status: string): string => {
    switch (status.toLowerCase()) {
        case 'approved':
            return 'bg-emerald-500 dark:bg-emerald-400';
        case 'rejected':
            return 'bg-red-500 dark:bg-red-400';
        default:
            return 'bg-amber-500 dark:bg-amber-400';
    }
};

/** Status colors for charts and dots, as hex so ApexCharts can use them. Checked ≥ 3:1 against the card surface. */
export const STATUS_CHART_COLORS: Record<'light' | 'dark', Record<SubmissionStatus, string>> = {
    light: { Pending: '#d97706', Approved: '#059669', Rejected: '#dc2626' },
    dark: { Pending: '#fbbf24', Approved: '#34d399', Rejected: '#f87171' },
};
