<?php

namespace App\Http\Controllers;

use App\Models\AbsentJustification;
use App\Models\Batch;
use App\Models\Employee;
use App\Models\Participant;
use App\Models\PendingNotification;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Submission;
use App\Notifications\ParticipantAdded;
use App\Notifications\ParticipantRemoved;
use App\Support\FlashMessage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParticipantController extends Controller
{
    /**
     * Kunin ang lahat ng empcodes na naka-enroll na sa KAHIT ANONG batch
     * ng parehong program. Isang beses lang pwede maging participant
     * ang isang employee per program.
     */
    private function enrolledEmpcodesInProgram(Batch $batch)
    {
        $batchIds = Batch::where('program_code', $batch->program_code)->pluck('id');

        return Participant::whereIn('batch_id', $batchIds)->pluck('empcode');
    }

    /**
     * Burahin ang justification memo (file + record) kung meron.
     */
    private function deleteJustification(Participant $participant): void
    {
        if ($participant->justification) {
            Storage::disk('public')->delete($participant->justification->file_path);
            $participant->justification->delete();
        }
    }

    /**
     * Search ng employees na pwedeng i-add sa batch.
     *
     * GET /participants/search?q=juan&batch_id=5
     */
    public function search(Request $request)
    {
        $q = $request->query('q');
        $batchId = $request->query('batch_id');

        $batch = Batch::find($batchId);

        $existing = $batch
            ? $this->enrolledEmpcodesInProgram($batch)
            : collect();

        $employees = Employee::query()
            ->when($q, function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('LASTNAME', 'LIKE', "%{$q}%")
                        ->orWhere('FIRSTNAME', 'LIKE', "%{$q}%")
                        ->orWhere('EMPCODE', 'LIKE', "%{$q}%");
                });
            })
            ->whereNotIn('EMPCODE', $existing)
            ->orderBy('LASTNAME')
            ->limit(10)
            ->get();

        return response()->json(
            $employees->map(fn ($e) => [
                'empcode' => $e->EMPCODE,
                'name' => $e->name,
            ])->values()
        );
    }

    /**
     * Bulk add ng participants sa isang batch.
     * ✅ Default attendance: Pending, hours: 0
     */
    public function store(Request $request)
    {
        $request->validate([
            'batch_id' => 'required|exists:batches,id',
            'empcodes' => 'required|array|min:1',
            'empcodes.*' => 'required|string|exists:employees,EMPCODE',
        ]);

        $batch = Batch::findOrFail($request->batch_id);

        $enrolled = $this->enrolledEmpcodesInProgram($batch)->toArray();

        $sort = Participant::where('batch_id', $batch->id)->count();

        $added = 0;
        $skipped = [];

        foreach ($request->empcodes as $empcode) {
            if (in_array($empcode, $enrolled)) {
                $skipped[] = $empcode;

                continue;
            }

            $participant = Participant::create([
                'sort_order' => ++$sort,
                'batch_id' => $batch->id,
                'empcode' => $empcode,
                'attendance' => 'Pending',
                'hours' => 0,
                'added_by' => auth()->user()->name ?? 'system',
            ]);

            PendingNotification::notifyOrQueue($empcode, new ParticipantAdded($participant));

            $enrolled[] = $empcode;
            $added++;
        }

        if ($skipped) {
            $names = Employee::whereIn('EMPCODE', $skipped)
                ->get()
                ->map(fn ($e) => $e->name)
                ->implode(', ');

            return back()->with($added ? 'success' : 'error', $added
                ? FlashMessage::make(
                    "{$added} participant(s) added to {$batch->batch}",
                    "They were notified. Skipped because they're already in another batch of this program: {$names}.",
                )
                : FlashMessage::make(
                    'No participants added',
                    "Already enrolled in another batch of this program: {$names}.",
                    'Remove them from the other batch first if they should move.',
                ));
        }

        return back()->with('success', FlashMessage::make(
            "{$added} participant(s) added to {$batch->batch}",
            'Each one was notified and can now see this program under My Programs.',
            'Track their attendance and requirements from the batch.',
        ));
    }

    /**
     * Update ng attendance ng isang participant.
     *
     * Rules:
     *  - Pending  → hours = 0; buburahin ang memo kung meron
     *  - Complete → required ang hours (kahit ilang value, walang max cap);
     *               buburahin ang memo kung meron
     *  - Absent   → required ang justification memo (file); hours = 0
     *
     * POST /participants/{participant}/attendance  (multipart/form-data)
     */
    public function updateAttendance(Request $request, Participant $participant)
    {
        $request->validate([
            'attendance' => 'required|in:Pending,Complete,Absent',

            // I-validate lang ang hours kapag Complete; kapag hindi, huwag pansinin
            'hours' => 'exclude_unless:attendance,Complete|required|numeric|min:0.5',

            // I-validate lang ang file kapag Absent; required lang kung wala pang naka-upload na memo
            'justification' => [
                'exclude_unless:attendance,Absent',
                $participant->justification ? 'nullable' : 'required',
                'file',
                'mimes:pdf,doc,docx,jpg,jpeg,png',
                'max:5120',
            ],
        ], [
            'hours.required' => 'Please enter the completed hours.',
            'justification.required' => 'Please upload the justification memo for the absence.',
        ]);

        switch ($request->attendance) {

            case 'Pending':
                $this->deleteJustification($participant); // ✅ linisin ang memo
                $participant->update([
                    'attendance' => 'Pending',
                    'hours' => 0,
                ]);
                break;

            case 'Complete':
                $hours = (float) $request->hours;

                $this->deleteJustification($participant); // ✅ linisin ang memo
                $participant->update([
                    'attendance' => 'Complete',
                    'hours' => $hours,
                ]);
                break;

            case 'Absent':
                // Mag-save lang ng file kung may bagong in-upload
                if ($request->hasFile('justification')) {
                    $upload = AbsentJustification::attributesForUpload($request->file('justification'), $request->user());

                    if ($participant->justification) {
                        Storage::disk('public')->delete($participant->justification->file_path);
                        $participant->justification->update($upload);
                    } else {
                        $participant->justification()->create($upload);
                    }
                }

                $participant->update([
                    'attendance' => 'Absent',
                    'hours' => 0,
                ]);
                break;
        }

        return back()->with('success', FlashMessage::make(
            'Attendance updated',
            "{$participant->empcode} is now marked {$participant->attendance}.",
        ));
    }

    /**
     * Burahin ang na-upload na justification memo ng isang Absent participant,
     * nang hindi kinakailangang baguhin ang buong attendance record.
     * Kapag naubos ang memo habang Absent pa, ibabalik sa Pending — dahil
     * required ang memo para valid ang Absent status (tingnan ang
     * updateAttendance() sa taas).
     *
     * DELETE /participants/{participant}/justification
     */
    public function destroyJustification(Participant $participant)
    {
        abort_if(! $participant->justification, 404);

        $this->deleteJustification($participant);

        if ($participant->attendance === 'Absent') {
            $participant->update(['attendance' => 'Pending']);
        }

        return back()->with('success', FlashMessage::make('Justification memo removed', "{$participant->empcode}'s attendance is back to {$participant->attendance}."));
    }

    public function applyToAll(Request $request, Participant $participant)
    {
        $request->validate([
            'attendance' => 'required|in:Complete',
            'hours' => 'required|numeric|min:0.5',
        ]);

        $batch = $participant->batch;
        $hours = (float) $request->hours;

        Participant::where('batch_id', $batch->id)
            ->where('attendance', '!=', 'Absent')
            ->update([
                'attendance' => 'Complete',
                'hours' => $hours,
            ]);

        return back()->with('success', FlashMessage::make(
            'Attendance applied to the whole batch',
            "Everyone not marked Absent in {$batch->batch} is now Complete with {$hours} hour(s).",
        ));
    }

    public function destroy(Participant $participant)
    {
        $this->deleteJustification($participant);

        $program = $participant->batch?->program;
        $batchLabel = $participant->batch?->batch ?? '';

        $pendingRequirementTitles = $participant->submissions()
            ->where('status', 'Pending')
            ->with('requirement')
            ->get()
            ->map(fn ($submission) => $submission->requirement?->title)
            ->filter()
            ->values()
            ->all();

        $empcode = $participant->empcode;

        $participant->delete();

        if ($program) {
            PendingNotification::notifyOrQueue($empcode, new ParticipantRemoved($program->title, $batchLabel, $pendingRequirementTitles));
        }

        return back()->with('success', FlashMessage::make(
            'Participant removed',
            "{$empcode} was removed from this batch and has been notified.",
        ));
    }

    public function bulkStore(Request $request)
    {
        $request->validate([
            'batch_id' => 'required|exists:batches,id',
            'empcodes' => 'required|string',
        ]);

        $batch = Batch::findOrFail($request->batch_id);

        // I-split sa newline, comma, semicolon, o space; alisin ang blanko
        $rawCodes = preg_split('/[\s,;]+/', $request->empcodes, -1, PREG_SPLIT_NO_EMPTY);

        // Alisin ang duplicates pero panatilihin ang order
        $codes = array_values(array_unique(array_map('trim', $rawCodes)));

        $enrolled = $this->enrolledEmpcodesInProgram($batch)->toArray();

        $sort = Participant::where('batch_id', $batch->id)->count();

        $results = [];

        foreach ($codes as $code) {
            $employee = Employee::where('EMPCODE', $code)->first();

            if (! $employee) {
                $results[] = [
                    'empcode' => $code,
                    'name' => null,
                    'status' => 'failed',
                    'reason' => 'Employee code not found.',
                ];

                continue;
            }

            if (in_array($employee->EMPCODE, $enrolled)) {
                $results[] = [
                    'empcode' => $employee->EMPCODE,
                    'name' => $employee->name,
                    'status' => 'failed',
                    'reason' => 'Already enrolled in another batch of this program.',
                ];

                continue;
            }

            $participant = Participant::create([
                'sort_order' => ++$sort,
                'batch_id' => $batch->id,
                'empcode' => $employee->EMPCODE,
                'attendance' => 'Pending',
                'hours' => 0,
                'added_by' => auth()->user()->name ?? 'system',
            ]);

            PendingNotification::notifyOrQueue($employee->EMPCODE, new ParticipantAdded($participant));

            $enrolled[] = $employee->EMPCODE;

            $results[] = [
                'empcode' => $employee->EMPCODE,
                'name' => $employee->name,
                'status' => 'success',
                'reason' => null,
            ];
        }

        $successCount = count(array_filter($results, fn ($r) => $r['status'] === 'success'));
        $failedCount = count($results) - $successCount;

        return back()->with('bulkResult', [
            'results' => $results,
            'success' => $successCount,
            'failed' => $failedCount,
        ]);
    }

    public function reorder(Request $request, Participant $participant)
    {
        $request->validate([
            'direction' => 'required|in:up,down',
        ]);

        // Kunin ang lahat ng participants ng batch, sorted by sort_order
        $siblings = Participant::where('batch_id', $participant->batch_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $index = $siblings->search(fn ($p) => $p->id === $participant->id);

        if ($request->direction === 'up' && $index > 0) {
            $swap = $siblings[$index - 1];
        } elseif ($request->direction === 'down' && $index < $siblings->count() - 1) {
            $swap = $siblings[$index + 1];
        } else {
            return back(); // nasa dulo/simula na, walang gagawin
        }

        // I-swap ang sort_order
        [$participant->sort_order, $swap->sort_order] = [$swap->sort_order, $participant->sort_order];

        // Edge case: kung magkapareho ang sort_order, i-normalize
        if ($participant->sort_order === $swap->sort_order) {
            $participant->sort_order = $index;
            $swap->sort_order = $request->direction === 'up' ? $index + 1 : $index - 1;
        }

        $participant->save();
        $swap->save();

        return back()->with('success', FlashMessage::make('Order updated', 'The new participant order is saved.'));
    }

    // GET /programs/{program}/participants/export
    // The participants of every batch in one CSV: the same columns as a batch's own
    // Export CSV, with one column per requirement found in any of the batches.
    public function export(Program $program): StreamedResponse
    {
        $batches = $program->batches()
            ->orderBy('sort_order')
            ->orderBy('date_start')
            ->orderBy('id')
            ->with(['requirements' => fn ($query) => $query->orderBy('id')])
            ->get();

        $requirementColumns = $batches
            ->flatMap(fn (Batch $batch) => $batch->requirements)
            ->map(fn (Requirement $requirement) => $this->requirementLabel($requirement))
            ->unique()
            ->values()
            ->all();

        $generatedAt = now()->format('M j, Y g:i A');
        $filename = Str::slug("{$program->program_code}-all-batches-participants-".now()->format('Ymd-His')).'.csv';

        return response()->streamDownload(function () use ($program, $batches, $requirementColumns, $generatedAt) {
            $out = fopen('php://output', 'w');

            // BOM so Excel opens the Filipino and accented characters correctly
            fwrite($out, "\xEF\xBB\xBF");

            $this->writeCsvRow($out, [
                'Program Code', 'Program Title', 'Batch', 'Status', 'Modality', 'Venue', 'Schedule', 'Total Hours',
                '#', 'Employee Name', 'Employee Code', 'Position', 'Office', 'Attendance', 'Hours',
                ...$requirementColumns,
                'Generated',
            ]);

            foreach ($batches as $batch) {
                $participants = $batch->participants()
                    ->with([
                        'employee',
                        'submissions' => fn ($query) => $query->whereNotNull('requirement_id')->orderBy('id'),
                    ])
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();

                foreach ($participants->values() as $index => $participant) {
                    $this->writeCsvRow($out, $this->exportRow($program, $batch, $participant, $index + 1, $requirementColumns, $generatedAt));
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * One participant's row. A requirement the participant's batch does not
     * have is marked "N/A", so it is not mistaken for a missing submission.
     *
     * @param  list<string>  $requirementColumns
     * @return list<string|int|float|null>
     */
    private function exportRow(Program $program, Batch $batch, Participant $participant, int $number, array $requirementColumns, string $generatedAt): array
    {
        $employee = $participant->employee;
        $requirementIds = $batch->requirements->mapWithKeys(fn (Requirement $requirement) => [$this->requirementLabel($requirement) => $requirement->id]);
        $submissionStatuses = $participant->submissions->mapWithKeys(fn (Submission $submission) => [
            $submission->requirement_id => $this->submissionStatusLabel($submission->status),
        ]);

        $cells = [
            $batch->program_code,
            $program->title,
            $batch->batch,
            $batch->status,
            $batch->modality,
            $batch->venue,
            $this->exportDate($batch->date_start).' - '.$this->exportDate($batch->date_end),
            $batch->hours,
            $number,
            $employee?->name ?? $participant->empcode,
            $participant->empcode,
            $employee?->getAttribute('POSITION'),
            $employee?->getAttribute('OFFICE/DIVISION') ?? $employee?->getAttribute('OFFICE'),
            $participant->attendance,
            $participant->attendance === 'Complete' ? $participant->hours : null,
        ];

        foreach ($requirementColumns as $label) {
            $requirementId = $requirementIds[$label] ?? null;

            $cells[] = $requirementId === null ? 'N/A' : ($submissionStatuses[$requirementId] ?? 'No submission');
        }

        $cells[] = $generatedAt;

        return $cells;
    }

    private function requirementLabel(Requirement $requirement): string
    {
        return $requirement->title ?? $requirement->name ?? "Req {$requirement->id}";
    }

    /**
     * The status as the participants window shows it: a submission that has
     * not been reviewed into Pending or Rejected counts as Approved.
     */
    private function submissionStatusLabel(?string $status): string
    {
        return match (Str::lower((string) $status)) {
            'rejected' => 'Rejected',
            'pending' => 'Pending',
            default => 'Approved',
        };
    }

    private function exportDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->format('M j, Y') : '—';
    }

    /**
     * Any value a spreadsheet would run as a formula is written with a leading ' to keep it plain text.
     *
     * @param  resource  $out
     * @param  array<int, mixed>  $cells
     */
    private function writeCsvRow($out, array $cells): void
    {
        fputcsv($out, array_map(function (mixed $cell): string {
            $text = (string) $cell;

            return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
        }, $cells));
    }
}
