<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Submission;
use App\Models\SubmissionActivityLog;
use App\Support\FlashMessage;
use App\Support\LiteMode;
use App\Support\SearchSuggester;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class SubmissionController extends Controller
{
    /** Requirement filter value for documents sent without a requirement. */
    public const OTHER_DOCUMENTS = '__other__';

    // GET /submissions
    // Global na "inbox" ng lahat ng requirement submissions, lintas sa lahat
    // ng program — hindi tulad ng per-program na Submissions tab (ProgramController@show).
    public function index(Request $request)
    {
        $query = Submission::with(['participant.employee', 'participant.justification', 'batch', 'requirement', 'program'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->tap(fn ($q) => $this->applyListFilters($q, $request))
            ->orderByDesc('submitted_at');

        $submissions = $query->paginate(LiteMode::perPage($request, 20))->withQueryString();

        return Inertia::render('Submissions/index', [
            'submissions' => $submissions,
            'programs' => Program::orderBy('title')->get(['id', 'program_code', 'title']),
            'requirements' => $this->requirementFilterOptions(),
            'regions' => Employee::query()->whereNotNull('REGION')->distinct()->orderBy('REGION')->pluck('REGION'),
            'filters' => $request->only(['status', 'program_code', 'requirement', 'region', 'search']),
            'suggestion' => SearchSuggester::forEmptyResults(
                $request->string('search'),
                $submissions->total(),
                fn () => Employee::whereHas('participants.submissions')->get(['FIRSTNAME', 'LASTNAME'])
                    ->flatMap(fn (Employee $employee) => [$employee->FIRSTNAME, $employee->LASTNAME])
                    ->merge(Requirement::distinct()->pluck('title')),
            ),
            // Deferred: whole-table counts load after the list paints (cards show a skeleton meanwhile).
            'stats' => Inertia::defer(fn () => [
                'total' => Submission::count(),
                'pending' => Submission::where('status', 'Pending')->count(),
                'approved' => Submission::where('status', 'Approved')->count(),
                'rejected' => Submission::where('status', 'Rejected')->count(),
            ]),
            // Deferred in its own group so the heavier breakdowns don't hold back the totals above.
            'dashboard' => Inertia::defer(fn () => $this->dashboard($request), 'dashboard'),
            // "Approve all" here spans every program, so it's superadmin only.
            'canApproveAll' => $request->user()->isSuperAdmin(),
            'approvablePendingCount' => $this->applyListFilters(Submission::where('status', 'Pending'), $request)->count(),
        ]);
    }

    /**
     * The Submissions page's overview panel. It follows the program,
     * requirement, region and search filters but never the status filter, so
     * the status split stays whole while the list shows one status.
     *
     * - approval_rate: Approved ÷ every submission in scope, as a percentage
     *   with one decimal; 0.0 when there are none.
     * - late: submitted after the end of their requirement's due date (the
     *   cards' "Late" badge), in any status. Documents without a requirement
     *   have no due date, so they are never late.
     * - oldest_pending_days: whole days the oldest Pending submission has
     *   waited since it was submitted (not days past its due date); null when
     *   nothing is pending.
     * - regions: the participant's REGION; submissions of employees without
     *   one are left out.
     *
     * @return array{
     *     totals: array{total: int, pending: int, approved: int, rejected: int, approval_rate: float},
     *     attention: array{pending: int, late: int, oldest_pending_days: int|null, oldest_pending_submitted_at: string|null},
     *     programs: list<array{program_code: string, title: string, pending: int}>,
     *     regions: list<array{name: string, pending: int, total: int}>,
     *     recently_reviewed: list<array{id: int, participant_name: string, requirement_title: string, status: string, reviewer_name: string|null, reviewed_at: string|null}>
     * }
     */
    private function dashboard(Request $request): array
    {
        $scoped = fn (): Builder => $this->applyListFilters(Submission::query(), $request);

        $totals = $scoped()->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN submissions.status = ? THEN 1 ELSE 0 END) as pending', ['Pending'])
            ->selectRaw('SUM(CASE WHEN submissions.status = ? THEN 1 ELSE 0 END) as approved', ['Approved'])
            ->selectRaw('SUM(CASE WHEN submissions.status = ? THEN 1 ELSE 0 END) as rejected', ['Rejected'])
            ->selectRaw('MIN(CASE WHEN submissions.status = ? THEN submissions.submitted_at END) as oldest_pending_at', ['Pending'])
            ->first();

        $total = (int) $totals->total;
        $pending = (int) $totals->pending;
        $approved = (int) $totals->approved;
        $oldestPendingAt = $totals->oldest_pending_at ? Carbon::parse($totals->oldest_pending_at) : null;

        $late = $scoped()
            ->whereHas('requirement', fn (Builder $requirement) => $requirement
                ->whereRaw('DATE(requirements.due_date) < DATE(submissions.submitted_at)'))
            ->count();

        $pendingByProgram = $scoped()->toBase()
            ->where('submissions.status', 'Pending')
            ->select('submissions.program_code')
            ->selectRaw('COUNT(*) as pending')
            ->groupBy('submissions.program_code')
            ->orderByDesc('pending')
            ->orderBy('submissions.program_code')
            ->limit(5)
            ->get();

        $programTitles = Program::whereIn('program_code', $pendingByProgram->pluck('program_code'))->pluck('title', 'program_code');

        // One region per EMPCODE: the column isn't unique, and a duplicate row must not count a submission twice.
        $employeeRegions = Employee::query()->toBase()
            ->select('EMPCODE')
            ->selectRaw('MIN(REGION) as region')
            ->whereNotNull('REGION')
            ->where('REGION', '<>', '')
            ->groupBy('EMPCODE');

        $regions = $scoped()->toBase()
            ->join('participants as dashboard_participants', 'dashboard_participants.id', '=', 'submissions.participant_id')
            ->joinSub($employeeRegions, 'dashboard_regions', 'dashboard_regions.EMPCODE', '=', 'dashboard_participants.empcode')
            ->select('dashboard_regions.region')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN submissions.status = ? THEN 1 ELSE 0 END) as pending', ['Pending'])
            ->groupBy('dashboard_regions.region')
            ->orderByDesc('pending')
            ->orderByDesc('total')
            ->orderBy('dashboard_regions.region')
            ->get();

        $recentlyReviewed = $scoped()
            ->with(['participant.employee', 'requirement'])
            ->whereIn('status', ['Approved', 'Rejected'])
            ->whereNotNull('reviewed_at')
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return [
            'totals' => [
                'total' => $total,
                'pending' => $pending,
                'approved' => $approved,
                'rejected' => (int) $totals->rejected,
                'approval_rate' => $total > 0 ? round($approved / $total * 100, 1) : 0.0,
            ],
            'attention' => [
                'pending' => $pending,
                'late' => $late,
                'oldest_pending_days' => $oldestPendingAt
                    ? max(0, (int) $oldestPendingAt->copy()->startOfDay()->diffInDays(now()->startOfDay()))
                    : null,
                'oldest_pending_submitted_at' => $oldestPendingAt?->toIso8601String(),
            ],
            'programs' => $pendingByProgram->map(fn (object $row) => [
                'program_code' => $row->program_code,
                'title' => $programTitles[$row->program_code] ?? $row->program_code,
                'pending' => (int) $row->pending,
            ])->values()->all(),
            'regions' => $regions->map(fn (object $row) => [
                'name' => $row->region,
                'pending' => (int) $row->pending,
                'total' => (int) $row->total,
            ])->values()->all(),
            'recently_reviewed' => $recentlyReviewed->map(fn (Submission $submission) => [
                'id' => $submission->id,
                'participant_name' => $submission->participant?->employee?->name ?? $submission->participant?->empcode ?? '—',
                'requirement_title' => $submission->displayTitle(),
                'status' => $submission->status,
                'reviewer_name' => $submission->reviewed_by,
                'reviewed_at' => $submission->reviewed_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    public function store(Request $request)
    {
        $request->validate([
            'participant_id' => 'required|exists:participants,id',
            'program_code' => 'required',
            'batch_id' => 'required|exists:batches,id',
            // Without a requirement it is an "other document", which needs its own title
            'requirement_id' => 'nullable|exists:requirements,id',
            'document_title' => 'nullable|required_without:requirement_id|string|max:255',
            'submission_id' => 'nullable|integer',
            'status' => 'nullable|in:Pending,Approved,Rejected',
            'notes' => 'nullable|string',
            'remarks' => 'nullable|string|max:2000',
            'file' => 'nullable|mimes:pdf|max:20480',
        ]);

        // Hanapin kung may existing na submission para sa participant+requirement
        $submission = $request->filled('requirement_id')
            ? Submission::where('participant_id', $request->participant_id)
                ->where('requirement_id', $request->requirement_id)
                ->first()
            : Submission::where('participant_id', $request->participant_id)
                ->whereNull('requirement_id')
                ->find($request->submission_id);

        if (! $request->filled('requirement_id') && ! $submission && ! $request->hasFile('file')) {
            return back()->withErrors(['file' => 'Please attach a PDF file.']);
        }

        $path = $submission?->file_path;

        if ($request->hasFile('file')) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            $file = $request->file('file');
            $filename = time().'_'.$this->sanitizeFilename($file->getClientOriginalName());
            $path = $file->storeAs('submissions', $filename, 'public');
        }

        $data = [
            'participant_id' => $request->participant_id,
            'program_code' => $request->program_code,
            'batch_id' => $request->batch_id,
            'requirement_id' => $request->requirement_id,
            'document_title' => $request->filled('requirement_id') ? $submission?->document_title : $request->document_title,
            'status' => $request->status ?? ($submission->status ?? 'Pending'),
            'file_path' => $path,
            'notes' => $request->notes ?? $submission?->notes ?? '',
            'remarks' => $request->remarks ?? $submission?->remarks,
            'submitted_at' => $path ? Carbon::now() : $submission?->submitted_at,
            'reviewed_at' => $request->filled('status') ? Carbon::now() : $submission?->reviewed_at,
            'reviewed_by' => $request->filled('status') ? ($request->user()->name ?? 'System') : $submission?->reviewed_by,
            // Empcode ng unang nag-encode/nag-upload — hindi ito nababago ng mga susunod na edit.
            'added_by' => $submission ? $submission->added_by : $request->user()?->empcode,
        ];

        if ($submission) {
            $submission->update($data);

            $changedFields = array_keys(collect($submission->getChanges())->except('updated_at')->all());
            if (! empty($changedFields)) {
                $this->logActivity($request, $submission, 'updated', ['changed_fields' => $changedFields]);
            }
        } else {
            $submission = Submission::create($data);
            $this->logActivity($request, $submission, 'encoded', ['file_uploaded' => $request->hasFile('file')]);
        }

        return back()->with('success', FlashMessage::make(
            'Submission saved',
            "{$submission->participant?->employee?->name}'s {$submission->requirement?->title} is saved as {$submission->status}.",
            $submission->status === 'Pending' ? 'Review it when you are ready; it is waiting under Pending.' : null,
        ));
    }

    /**
     * Review ng submission — Approve o Reject, may remarks.
     */
    public function review(Request $request, Submission $submission)
    {
        $validated = $request->validate([
            'status' => 'required|in:Approved,Rejected',
            'remarks' => 'nullable|string|max:2000',
        ]);

        $submission->update([
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? null,
            'reviewed_at' => Carbon::now(),
            'reviewed_by' => $request->user()->name ?? 'System',
        ]);

        $this->logActivity($request, $submission, 'reviewed', ['remarks' => $validated['remarks'] ?? null]);

        return back()->with('success', FlashMessage::make(
            "Submission {$validated['status']}",
            "{$submission->participant?->employee?->name}'s {$submission->requirement?->title} is now marked {$validated['status']}.",
            $validated['status'] === 'Rejected'
                ? 'They can see your remarks in My Programs and upload a new file.'
                : 'It now counts toward their completed requirements.',
        ));
    }

    /**
     * PATCH /submissions/{submission}/submitted-at (admins and above)
     *
     * Corrects the date a requirement was submitted — e.g. it was handed in
     * on time but encoded late — which also clears a wrong "Late" indication.
     */
    public function updateSubmittedAt(Request $request, Submission $submission): RedirectResponse
    {
        $validated = $request->validate([
            'submitted_at' => 'required|date|before_or_equal:now',
        ], [
            'submitted_at.before_or_equal' => 'The submission date cannot be in the future.',
        ]);

        $previous = $submission->submitted_at?->toDateTimeString();
        $submission->update(['submitted_at' => Carbon::parse($validated['submitted_at'])]);

        $this->logActivity($request, $submission, 'updated', [
            'changed_fields' => ['submitted_at'],
            'previous_submitted_at' => $previous,
            'new_submitted_at' => $submission->submitted_at->toDateTimeString(),
        ]);

        return back()->with('success', FlashMessage::make(
            'Submission date updated',
            'The new date is saved and the On time / Late label was recalculated.',
        ));
    }

    /**
     * POST /programs/{program}/submissions/approve-all (superadmins only)
     *
     * Approves every Pending submission of one program — optionally only one
     * batch — so superadmins don't have to review them one by one. Rejected
     * submissions are left untouched.
     */
    public function approveAllForProgram(Request $request, Program $program): RedirectResponse
    {
        $validated = $request->validate([
            'batch_id' => 'nullable|integer|exists:batches,id',
        ]);

        $query = Submission::where('program_code', $program->program_code)
            ->when($validated['batch_id'] ?? null, fn ($q, $batchId) => $q->where('batch_id', $batchId));

        $count = $this->approvePending($request, $query);

        return back()->with('success', $count
            ? FlashMessage::make("{$count} submission(s) approved", "Every pending submission in \"{$program->title}\" is now Approved.")
            : FlashMessage::make('Nothing to approve', 'There are no pending submissions to approve.'));
    }

    /**
     * POST /submissions/approve-all (superadmins only)
     *
     * Approves every Pending submission across all programs, narrowed by the
     * same program/requirement/region/search filters the global Submissions page is showing.
     */
    public function approveAll(Request $request): RedirectResponse
    {
        $request->validate([
            'program_code' => 'nullable|string',
            'requirement' => 'nullable|string',
            'region' => 'nullable|string',
            'search' => 'nullable|string',
        ]);

        $query = $this->applyListFilters(Submission::query(), $request);

        $count = $this->approvePending($request, $query);

        return back()->with('success', $count
            ? FlashMessage::make("{$count} submission(s) approved", 'Every pending submission in the current list is now Approved.')
            : FlashMessage::make('Nothing to approve', 'There are no pending submissions to approve.'));
    }

    /**
     * Program, region and search filters of the global Submissions page — shared by the
     * list and "Approve all" so the bulk action matches what is shown.
     *
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    private function applyListFilters(Builder $query, Request $request): Builder
    {
        return $query
            ->when($request->filled('program_code'), fn ($q) => $q->where('program_code', $request->program_code))
            ->when($request->filled('requirement'), fn ($q) => $this->whereRequirement($q, $request->string('requirement')->toString()))
            ->when($request->filled('region'), fn ($q) => $q->whereHas('participant.employee', fn ($e) => $e->where('REGION', $request->string('region'))))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->string('search');
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('participant.employee', function ($e) use ($search) {
                        $e->where('FIRSTNAME', 'like', "%{$search}%")
                            ->orWhere('LASTNAME', 'like', "%{$search}%")
                            ->orWhere('EMPCODE', 'like', "%{$search}%");
                    })->orWhereHas('requirement', fn ($r) => $r->where('title', 'like', "%{$search}%"))
                        ->orWhere('document_title', 'like', "%{$search}%");
                });
            });
    }

    /**
     * Submissions for one requirement title (e.g. "REAP", in any program or
     * batch), including those whose requirement was deleted since: they keep
     * its title in document_title. OTHER_DOCUMENTS means documents sent
     * without a requirement.
     *
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    private function whereRequirement(Builder $query, string $title): Builder
    {
        if ($title === self::OTHER_DOCUMENTS) {
            return $query->whereNull('requirement_id')->where(fn (Builder $other) => $other
                ->whereNull('document_title')
                ->orWhereNotIn('document_title', Requirement::query()->whereNotNull('title')->select('title')));
        }

        return $query->where(fn (Builder $match) => $match
            ->whereHas('requirement', fn (Builder $requirement) => $requirement->where('title', $title))
            ->orWhere(fn (Builder $kept) => $kept->whereNull('requirement_id')->where('document_title', $title)));
    }

    /**
     * The requirement filter's choices: one per requirement title, e.g.
     * "REAP — Terminal Report and Re-entry Action Plan", then "Other documents".
     *
     * @return list<array{value: string, label: string}>
     */
    private function requirementFilterOptions(): array
    {
        return Requirement::query()
            ->selectRaw('title, MIN(name) as name')
            ->whereNotNull('title')
            ->where('title', '<>', '')
            ->groupBy('title')
            ->orderBy('title')
            ->get()
            ->map(fn (Requirement $requirement) => [
                'value' => $requirement->title,
                'label' => filled($requirement->name) && $requirement->name !== $requirement->title
                    ? "{$requirement->title} — {$requirement->name}"
                    : $requirement->title,
            ])
            ->push(['value' => self::OTHER_DOCUMENTS, 'label' => 'Other documents (no requirement)'])
            ->values()
            ->all();
    }

    /**
     * Approves the Pending submissions matched by the query, logging each one
     * the same way a single review is logged. Returns how many were approved.
     *
     * @param  Builder<Submission>  $query
     */
    private function approvePending(Request $request, Builder $query): int
    {
        $reviewer = $request->user()->name ?? 'System';
        $count = 0;

        $query->where('status', 'Pending')
            ->with(['participant.employee', 'requirement', 'batch'])
            ->chunkById(200, function ($submissions) use ($request, $reviewer, &$count) {
                foreach ($submissions as $submission) {
                    $submission->update([
                        'status' => 'Approved',
                        'reviewed_at' => Carbon::now(),
                        'reviewed_by' => $reviewer,
                    ]);
                    $this->logActivity($request, $submission, 'reviewed', ['bulk_approved' => true]);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Delete ng submission, kasama ang file nito sa storage.
     */
    public function destroy(Request $request, Submission $submission)
    {
        $this->logActivity($request, $submission, 'deleted');

        if ($submission->file_path) {
            Storage::disk('public')->delete($submission->file_path);
        }

        $submission->delete();

        return back()->with('success', FlashMessage::make('Submission deleted', 'The file and its record were removed. The participant can submit again.'));
    }

    /**
     * Strip directory components and any character outside a safe allow-list
     * from a user-supplied filename before it's used to build a storage path.
     */
    private function sanitizeFilename(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9_\-.]/', '_', basename($name));
    }

    /**
     * I-record ang isang row sa "daily monitoring" audit trail ng submissions
     * — ginagamit ng hidden na `/submissions/activity-log` na page.
     *
     * @param  array<string, mixed>|null  $meta
     */
    private function logActivity(Request $request, Submission $submission, string $action, ?array $meta = null): void
    {
        $submission->loadMissing(['participant.employee', 'requirement', 'batch']);

        SubmissionActivityLog::create([
            'submission_id' => $submission->id,
            'participant_name' => $submission->participant?->employee?->name,
            'requirement_name' => $submission->requirement?->name ?? $submission->document_title,
            'program_code' => $submission->program_code,
            'batch_label' => $submission->batch?->batch,
            'action' => $action,
            'status' => $submission->status,
            'performed_by' => $request->user()->name ?? 'System',
            'meta' => $meta,
        ]);
    }
}
