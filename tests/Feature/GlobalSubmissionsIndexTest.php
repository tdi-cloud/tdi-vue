<?php

use App\Models\Batch;
use App\Models\Employee;
use App\Models\Participant;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function globalSubIndexAdmin(string $empcode): User
{
    return User::factory()->create(['empcode' => $empcode, 'access' => 'admin']);
}

function globalSubIndexEmployee(string $empcode, string $lastname, string $region = 'NCR'): Employee
{
    return Employee::forceCreate([
        'EMPCODE' => $empcode,
        'OFFICE/DIVISION' => 'Test Division',
        'LASTNAME' => $lastname,
        'FIRSTNAME' => 'Juan',
        'MI' => 'D',
        'POSITION' => 'Test Position',
        'SG' => '10',
        'PLANTILLA STATUS' => 'Permanent',
        'SEX' => 'M',
        'REGION' => $region,
        'OFFICE' => 'Test Office',
        'LOCATION' => 'Main',
        'SECTION' => 'Test Section',
        'UNIT' => 'Test Unit',
    ]);
}

/**
 * @return array{0: Program, 1: Batch, 2: Requirement}
 */
function globalSubIndexSetup(string $programTitle): array
{
    $program = Program::create([
        'title' => $programTitle,
        'modality' => 'Onsite',
        'pax' => '20',
        'category' => 'Regional',
        'type' => 'TECHNICAL',
        'initiated' => 'NTTA',
        'cost' => '0',
        'fund' => 'Test',
        'origin' => 'Local',
    ]);

    $batch = Batch::create([
        'program_code' => $program->program_code,
        'batch' => 'Batch 1',
        'status' => 'Ongoing',
        'modality' => 'Onsite',
        'date_start' => now()->subMonth()->toDateString(),
        'date_end' => now()->subDays(20)->toDateString(),
        'time_start' => '08:00',
        'time_end' => '17:00',
        'days' => '2',
        'hours' => '16',
    ]);

    $requirement = Requirement::create([
        'batch_id' => $batch->id,
        'title' => 'TREAP',
        'name' => Requirement::nameFor('TREAP'),
        'due_date' => now()->addWeek()->toDateString(),
        'is_required' => true,
    ]);

    return [$program, $batch, $requirement];
}

function globalSubIndexSubmission(Program $program, Batch $batch, Requirement $requirement, string $empcode, string $status): Submission
{
    $participant = Participant::create([
        'sort_order' => 1, 'batch_id' => $batch->id, 'empcode' => $empcode,
        'attendance' => 'Complete', 'hours' => 16, 'added_by' => 'system',
    ]);

    return Submission::create([
        'participant_id' => $participant->id,
        'program_code' => $program->program_code,
        'batch_id' => $batch->id,
        'requirement_id' => $requirement->id,
        'status' => $status,
        'file_path' => 'submissions/test.pdf',
        'submitted_at' => now(),
    ]);
}

/**
 * Loads the page with the given filters and returns its deferred `dashboard` prop.
 *
 * @param  array<string, string>  $query
 * @return array<string, mixed>
 */
function globalSubIndexDashboard(User $admin, array $query = []): array
{
    $dashboard = null;

    test()->actingAs($admin)->get(route('submissions.index', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$dashboard) {
            $page->missing('dashboard')
                ->loadDeferredProps('dashboard', function (Assert $reload) use (&$dashboard) {
                    $dashboard = $reload->toArray()['props']['dashboard'];
                });
        });

    return $dashboard;
}

function globalSubIndexRequirement(Batch $batch, string $title, string $dueDate): Requirement
{
    return Requirement::create([
        'batch_id' => $batch->id,
        'title' => $title,
        'name' => Requirement::nameFor($title),
        'due_date' => $dueDate,
        'is_required' => true,
    ]);
}

test('admin can view submissions across multiple programs on the global submissions page', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-01');

    [$programA, $batchA, $reqA] = globalSubIndexSetup('Global Submissions Test Program A');
    [$programB, $batchB, $reqB] = globalSubIndexSetup('Global Submissions Test Program B');

    $empA = globalSubIndexEmployee('EMP-GSI-01', 'Santos');
    $empB = globalSubIndexEmployee('EMP-GSI-02', 'Reyes');

    globalSubIndexSubmission($programA, $batchA, $reqA, $empA->EMPCODE, 'Pending');
    globalSubIndexSubmission($programB, $batchB, $reqB, $empB->EMPCODE, 'Approved');

    $response = $this->actingAs($admin)->get(route('submissions.index'));
    $response->assertOk();

    $data = collect($response->inertiaProps('submissions')['data']);
    expect($data)->toHaveCount(2);
    expect($data->pluck('program.program_code')->sort()->values()->all())
        ->toBe(collect([$programA->program_code, $programB->program_code])->sort()->values()->all());

    $response->assertInertia(fn ($page) => $page
        ->missing('stats')
        ->loadDeferredProps(fn ($reload) => $reload
            ->where('stats.total', 2)
            ->where('stats.pending', 1)
            ->where('stats.approved', 1)));
});

test('status filter narrows the global submissions list', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-02');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Status Filter Program');

    $empPending = globalSubIndexEmployee('EMP-GSI-03', 'Cruz');
    $empApproved = globalSubIndexEmployee('EMP-GSI-04', 'Bautista');

    globalSubIndexSubmission($program, $batch, $requirement, $empPending->EMPCODE, 'Pending');
    globalSubIndexSubmission($program, $batch, $requirement, $empApproved->EMPCODE, 'Approved');

    $response = $this->actingAs($admin)->get(route('submissions.index', ['status' => 'Pending']));
    $response->assertOk();

    $data = collect($response->inertiaProps('submissions')['data']);
    expect($data)->toHaveCount(1);
    expect($data->first()['status'])->toBe('Pending');
});

test('program filter narrows the global submissions list to one program', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-03');
    [$programA, $batchA, $reqA] = globalSubIndexSetup('Global Submissions Program Filter A');
    [$programB, $batchB, $reqB] = globalSubIndexSetup('Global Submissions Program Filter B');

    $empA = globalSubIndexEmployee('EMP-GSI-05', 'Garcia');
    $empB = globalSubIndexEmployee('EMP-GSI-06', 'Villanueva');

    globalSubIndexSubmission($programA, $batchA, $reqA, $empA->EMPCODE, 'Pending');
    globalSubIndexSubmission($programB, $batchB, $reqB, $empB->EMPCODE, 'Pending');

    $response = $this->actingAs($admin)->get(route('submissions.index', ['program_code' => $programA->program_code]));
    $response->assertOk();

    $data = collect($response->inertiaProps('submissions')['data']);
    expect($data)->toHaveCount(1);
    expect($data->first()['program_code'])->toBe($programA->program_code);
});

test('search filter matches by employee name, empcode, or requirement title', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-04');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Search Program');

    $target = globalSubIndexEmployee('EMP-GSI-UNIQUE-07', 'Fernandez');
    $other = globalSubIndexEmployee('EMP-GSI-08', 'Torres');

    globalSubIndexSubmission($program, $batch, $requirement, $target->EMPCODE, 'Pending');
    globalSubIndexSubmission($program, $batch, $requirement, $other->EMPCODE, 'Pending');

    $response = $this->actingAs($admin)->get(route('submissions.index', ['search' => 'Fernandez']));
    $response->assertOk();

    $data = collect($response->inertiaProps('submissions')['data']);
    expect($data)->toHaveCount(1);
    expect($data->first()['participant']['empcode'])->toBe($target->EMPCODE);
});

test('each submission exposes the participant attendance and justification for inline editing', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-05');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Attendance Program');

    $employee = globalSubIndexEmployee('EMP-GSI-09', 'Aquino');
    $submission = globalSubIndexSubmission($program, $batch, $requirement, $employee->EMPCODE, 'Pending');
    $submission->participant->update(['attendance' => 'Complete', 'hours' => 16]);

    $response = $this->actingAs($admin)->get(route('submissions.index'));
    $response->assertOk();

    $data = collect($response->inertiaProps('submissions')['data']);
    $row = $data->first();
    expect($row['participant']['attendance'])->toBe('Complete');
    expect($row['participant']['hours'])->toEqual(16);
    expect($row['participant'])->toHaveKey('justification');
});

test('non-admin users cannot access the global submissions page', function () {
    $employee = globalSubIndexEmployee('EMP-GSI-REG-01', 'Reyes');
    $user = User::factory()->create(['empcode' => $employee->EMPCODE, 'access' => 'user']);

    $this->actingAs($user)->get(route('submissions.index'))->assertForbidden();
});

test('a misspelled submissions search with no results suggests the closest known word', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-SUGGEST');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Suggestion Program');
    $employee = globalSubIndexEmployee('EMP-GSI-SUGGEST-01', 'Fernandez');
    globalSubIndexSubmission($program, $batch, $requirement, $employee->EMPCODE, 'Pending');

    $typo = $this->actingAs($admin)->get(route('submissions.index', ['search' => 'Fernandes']));
    expect($typo->inertiaProps('submissions')['data'])->toBeEmpty()
        ->and($typo->inertiaProps('suggestion'))->toBe('fernandez');

    $exact = $this->actingAs($admin)->get(route('submissions.index', ['search' => 'Fernandez']));
    expect($exact->inertiaProps('suggestion'))->toBeNull();
});

test('region filter narrows the global submissions list to employees of one region', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-RG');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Region Filter Program');

    $empNcr = globalSubIndexEmployee('EMP-GSI-RG-01', 'Mendoza', 'NCR');
    $empVii = globalSubIndexEmployee('EMP-GSI-RG-02', 'Aquino', 'Region VII');

    globalSubIndexSubmission($program, $batch, $requirement, $empNcr->EMPCODE, 'Pending');
    globalSubIndexSubmission($program, $batch, $requirement, $empVii->EMPCODE, 'Pending');

    $response = $this->actingAs($admin)->get(route('submissions.index', ['region' => 'Region VII']));
    $response->assertOk();

    $data = collect($response->inertiaProps('submissions')['data']);
    expect($data)->toHaveCount(1);
    expect($data->first()['participant']['empcode'])->toBe($empVii->EMPCODE);
    expect($response->inertiaProps('regions'))->toContain('NCR', 'Region VII');
    expect($response->inertiaProps('filters.region'))->toBe('Region VII');
    expect($response->inertiaProps('approvablePendingCount'))->toBe(1);
});

test('requirement filter narrows the list to one requirement title across programs, and lists every title to choose from', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-REQ1');
    [$programA, $batchA, $treapA] = globalSubIndexSetup('Global Submissions Requirement Filter A');
    [$programB, $batchB, $treapB] = globalSubIndexSetup('Global Submissions Requirement Filter B');
    $reapA = Requirement::create([
        'batch_id' => $batchA->id,
        'title' => 'REAP',
        'name' => Requirement::nameFor('REAP'),
        'due_date' => now()->addWeeks(2)->toDateString(),
        'is_required' => true,
    ]);

    globalSubIndexSubmission($programA, $batchA, $treapA, globalSubIndexEmployee('EMP-GSI-R1', 'Aquino')->EMPCODE, 'Pending');
    globalSubIndexSubmission($programB, $batchB, $treapB, globalSubIndexEmployee('EMP-GSI-R2', 'Mendoza')->EMPCODE, 'Approved');
    $reap = globalSubIndexSubmission($programA, $batchA, $reapA, globalSubIndexEmployee('EMP-GSI-R3', 'Ramos')->EMPCODE, 'Pending');

    $treapOnly = $this->actingAs($admin)->get(route('submissions.index', ['requirement' => 'TREAP']))->assertOk();

    expect(collect($treapOnly->inertiaProps('submissions')['data'])->pluck('requirement.title')->all())->toBe(['TREAP', 'TREAP'])
        ->and($treapOnly->inertiaProps('requirements'))->toBe([
            ['value' => 'REAP', 'label' => 'REAP — Terminal Report and Re-entry Action Plan'],
            ['value' => 'TREAP', 'label' => 'TREAP — Terminal Report'],
            ['value' => '__other__', 'label' => 'Other documents (no requirement)'],
        ]);

    $reapOnly = $this->actingAs($admin)->get(route('submissions.index', ['requirement' => 'REAP']))->assertOk();

    expect(collect($reapOnly->inertiaProps('submissions')['data'])->pluck('id')->all())->toBe([$reap->id])
        ->and($reapOnly->inertiaProps('filters.requirement'))->toBe('REAP');
});

test('the requirement filter keeps submissions of a deleted requirement under its title, and "Other documents" shows those sent without one', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-ADM-REQ2');
    [$programA, $batchA, $treapA] = globalSubIndexSetup('Global Submissions Requirement Kept A');
    [$programB, $batchB, $treapB] = globalSubIndexSetup('Global Submissions Requirement Kept B');

    $live = globalSubIndexSubmission($programA, $batchA, $treapA, globalSubIndexEmployee('EMP-GSI-K1', 'Lopez')->EMPCODE, 'Pending');
    $kept = globalSubIndexSubmission($programB, $batchB, $treapB, globalSubIndexEmployee('EMP-GSI-K2', 'Navarro')->EMPCODE, 'Pending');
    $treapB->delete();

    $otherParticipant = Participant::create([
        'sort_order' => 2, 'batch_id' => $batchA->id, 'empcode' => globalSubIndexEmployee('EMP-GSI-K3', 'Pascual')->EMPCODE,
        'attendance' => 'Complete', 'hours' => 16, 'added_by' => 'system',
    ]);
    $otherDocument = Submission::create([
        'participant_id' => $otherParticipant->id,
        'program_code' => $programA->program_code,
        'batch_id' => $batchA->id,
        'requirement_id' => null,
        'document_title' => 'Certificate of Completion',
        'status' => 'Pending',
        'file_path' => 'submissions/certificate.pdf',
        'submitted_at' => now(),
    ]);

    expect($kept->fresh()->requirement_id)->toBeNull();

    $treap = $this->actingAs($admin)->get(route('submissions.index', ['requirement' => 'TREAP']));
    expect(collect($treap->inertiaProps('submissions')['data'])->pluck('id')->sort()->values()->all())->toBe(collect([$live->id, $kept->id])->sort()->values()->all());

    $other = $this->actingAs($admin)->get(route('submissions.index', ['requirement' => '__other__']));
    expect(collect($other->inertiaProps('submissions')['data'])->pluck('id')->all())->toBe([$otherDocument->id]);
});

test('the dashboard counts every status, the approval rate, late submissions and the oldest pending wait', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-DB-ADM1');
    [$program, $batch, $treap] = globalSubIndexSetup('Global Submissions Dashboard Totals');
    $overdueReap = globalSubIndexRequirement($batch, 'REAP', now()->subDays(10)->toDateString());
    $dueTodayTdor = globalSubIndexRequirement($batch, 'TDOR', now()->toDateString());

    $oldestPending = globalSubIndexSubmission($program, $batch, $treap, globalSubIndexEmployee('EMP-GSI-DB-01', 'Santos')->EMPCODE, 'Pending');
    $oldestPending->update(['submitted_at' => now()->subDays(12)]);
    globalSubIndexSubmission($program, $batch, $overdueReap, globalSubIndexEmployee('EMP-GSI-DB-02', 'Reyes')->EMPCODE, 'Pending');
    globalSubIndexSubmission($program, $batch, $treap, globalSubIndexEmployee('EMP-GSI-DB-03', 'Cruz')->EMPCODE, 'Approved');
    globalSubIndexSubmission($program, $batch, $overdueReap, globalSubIndexEmployee('EMP-GSI-DB-04', 'Garcia')->EMPCODE, 'Approved');
    globalSubIndexSubmission($program, $batch, $treap, globalSubIndexEmployee('EMP-GSI-DB-05', 'Torres')->EMPCODE, 'Rejected');
    // Handed in on its due date: on time, not late.
    globalSubIndexSubmission($program, $batch, $dueTodayTdor, globalSubIndexEmployee('EMP-GSI-DB-06', 'Ramos')->EMPCODE, 'Approved')
        ->update(['submitted_at' => now()->startOfDay()->addMinute()]);

    $dashboard = globalSubIndexDashboard($admin);

    // JSON drops the ".0" of a whole percentage, so the totals are compared loosely.
    expect($dashboard['totals'])->toEqual([
        'total' => 6,
        'pending' => 2,
        'approved' => 3,
        'rejected' => 1,
        'approval_rate' => 50.0,
    ])
        ->and($dashboard['attention']['pending'])->toBe(2)
        ->and($dashboard['attention']['late'])->toBe(2)
        ->and($dashboard['attention']['oldest_pending_days'])->toBe(12)
        ->and($dashboard['attention']['oldest_pending_submitted_at'])->not->toBeNull();
});

test('the dashboard ranks the five programs with the most pending submissions', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-DB-ADM2');
    $pendingPerProgram = ['A' => 1, 'B' => 3, 'C' => 2, 'D' => 1, 'E' => 1, 'F' => 1];
    $programs = [];
    $employeeNumber = 0;

    foreach ($pendingPerProgram as $letter => $pending) {
        [$program, $batch, $requirement] = globalSubIndexSetup("Dashboard Program {$letter}");
        $programs[$letter] = $program;

        for ($i = 0; $i < $pending; $i++) {
            globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBP-'.++$employeeNumber, 'Lopez')->EMPCODE, 'Pending');
        }

        // Reviewed submissions never count toward the pending ranking.
        if ($letter === 'C') {
            globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBP-'.++$employeeNumber, 'Lopez')->EMPCODE, 'Approved');
        }
    }

    $dashboard = globalSubIndexDashboard($admin);

    expect($dashboard['programs'])->toBe([
        ['program_code' => $programs['B']->program_code, 'title' => 'Dashboard Program B', 'pending' => 3],
        ['program_code' => $programs['C']->program_code, 'title' => 'Dashboard Program C', 'pending' => 2],
        ['program_code' => $programs['A']->program_code, 'title' => 'Dashboard Program A', 'pending' => 1],
        ['program_code' => $programs['D']->program_code, 'title' => 'Dashboard Program D', 'pending' => 1],
        ['program_code' => $programs['E']->program_code, 'title' => 'Dashboard Program E', 'pending' => 1],
    ]);
});

test('the dashboard counts pending and total submissions per region, once per submission', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-DB-ADM3');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Dashboard Regions');

    $ncr = globalSubIndexEmployee('EMP-GSI-DBR-01', 'Mendoza', 'NCR');
    // A duplicate HR row for the same EMPCODE must not count the submission twice.
    globalSubIndexEmployee('EMP-GSI-DBR-01', 'Mendoza', 'NCR');

    globalSubIndexSubmission($program, $batch, $requirement, $ncr->EMPCODE, 'Pending');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBR-02', 'Aquino', 'NCR')->EMPCODE, 'Pending');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBR-03', 'Navarro', 'NCR')->EMPCODE, 'Approved');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBR-04', 'Pascual', 'Region VII')->EMPCODE, 'Approved');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBR-05', 'Dela Cruz', 'Region VII')->EMPCODE, 'Rejected');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBR-06', 'Ramos', 'CAR')->EMPCODE, 'Pending');
    // No region on file: counted in the totals but in no region row.
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBR-07', 'Lim', '')->EMPCODE, 'Pending');

    $dashboard = globalSubIndexDashboard($admin);

    expect($dashboard['regions'])->toBe([
        ['name' => 'NCR', 'pending' => 2, 'total' => 3],
        ['name' => 'CAR', 'pending' => 1, 'total' => 1],
        ['name' => 'Region VII', 'pending' => 0, 'total' => 2],
    ])
        ->and($dashboard['totals']['total'])->toBe(7);
});

test('the dashboard lists the five most recently reviewed submissions', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-DB-ADM4');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Dashboard Reviewed');

    $reviewed = collect(range(1, 6))->map(function (int $hoursAgo) use ($program, $batch, $requirement) {
        $submission = globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee("EMP-GSI-DBV-{$hoursAgo}", "Reviewed{$hoursAgo}")->EMPCODE, $hoursAgo === 2 ? 'Rejected' : 'Approved');
        $submission->update(['reviewed_at' => now()->subHours($hoursAgo), 'reviewed_by' => "Reviewer {$hoursAgo}"]);

        return $submission;
    });

    // Saved as Pending with a review date (the encode form allows it): not a review.
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBV-P', 'Waiting')->EMPCODE, 'Pending')
        ->update(['reviewed_at' => now(), 'reviewed_by' => 'Encoder']);

    $recent = globalSubIndexDashboard($admin)['recently_reviewed'];

    expect(collect($recent)->pluck('id')->all())->toBe($reviewed->take(5)->pluck('id')->all())
        ->and($recent[1])->toMatchArray([
            'participant_name' => 'Juan D. Reviewed2',
            'requirement_title' => 'TREAP',
            'status' => 'Rejected',
            'reviewer_name' => 'Reviewer 2',
        ])
        ->and($recent[1]['reviewed_at'])->not->toBeNull();
});

test('the dashboard follows the program, requirement, region and search filters', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-DB-ADM5');
    [$programA, $batchA, $treapA] = globalSubIndexSetup('Global Submissions Dashboard Filter A');
    [$programB, $batchB, $treapB] = globalSubIndexSetup('Global Submissions Dashboard Filter B');
    $reapB = globalSubIndexRequirement($batchB, 'REAP', now()->addWeeks(2)->toDateString());

    globalSubIndexSubmission($programA, $batchA, $treapA, globalSubIndexEmployee('EMP-GSI-DBF-01', 'Santos', 'NCR')->EMPCODE, 'Pending');
    globalSubIndexSubmission($programA, $batchA, $treapA, globalSubIndexEmployee('EMP-GSI-DBF-02', 'Reyes', 'Region VII')->EMPCODE, 'Approved');
    globalSubIndexSubmission($programB, $batchB, $treapB, globalSubIndexEmployee('EMP-GSI-DBF-03', 'Cruz', 'NCR')->EMPCODE, 'Rejected');
    globalSubIndexSubmission($programB, $batchB, $reapB, globalSubIndexEmployee('EMP-GSI-DBF-04', 'Fernandez', 'Region VII')->EMPCODE, 'Pending');

    $byProgram = globalSubIndexDashboard($admin, ['program_code' => $programA->program_code]);
    expect($byProgram['totals'])->toMatchArray(['total' => 2, 'pending' => 1, 'approved' => 1, 'rejected' => 0])
        ->and(collect($byProgram['programs'])->pluck('program_code')->all())->toBe([$programA->program_code]);

    $byRequirement = globalSubIndexDashboard($admin, ['requirement' => 'REAP']);
    expect($byRequirement['totals'])->toMatchArray(['total' => 1, 'pending' => 1])
        ->and(collect($byRequirement['programs'])->pluck('program_code')->all())->toBe([$programB->program_code]);

    $byRegion = globalSubIndexDashboard($admin, ['region' => 'NCR']);
    expect($byRegion['totals'])->toMatchArray(['total' => 2, 'pending' => 1, 'rejected' => 1])
        ->and($byRegion['regions'])->toBe([['name' => 'NCR', 'pending' => 1, 'total' => 2]]);

    $bySearch = globalSubIndexDashboard($admin, ['search' => 'Fernandez']);
    expect($bySearch['totals'])->toMatchArray(['total' => 1, 'pending' => 1, 'approved' => 0])
        ->and($bySearch['regions'])->toBe([['name' => 'Region VII', 'pending' => 1, 'total' => 1]]);
});

test('the status filter narrows the list but never the dashboard', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-DB-ADM6');
    [$program, $batch, $requirement] = globalSubIndexSetup('Global Submissions Dashboard Status');

    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBS-01', 'Santos')->EMPCODE, 'Pending');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBS-02', 'Reyes')->EMPCODE, 'Approved');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBS-03', 'Cruz')->EMPCODE, 'Approved');
    globalSubIndexSubmission($program, $batch, $requirement, globalSubIndexEmployee('EMP-GSI-DBS-04', 'Torres')->EMPCODE, 'Rejected')
        ->update(['reviewed_at' => now(), 'reviewed_by' => 'Reviewer']);

    $list = $this->actingAs($admin)->get(route('submissions.index', ['status' => 'Pending']));
    expect(collect($list->inertiaProps('submissions')['data'])->pluck('status')->all())->toBe(['Pending']);

    $dashboard = globalSubIndexDashboard($admin, ['status' => 'Pending']);

    expect($dashboard['totals'])->toEqual(['total' => 4, 'pending' => 1, 'approved' => 2, 'rejected' => 1, 'approval_rate' => 50.0])
        ->and($dashboard['regions'])->toBe([['name' => 'NCR', 'pending' => 1, 'total' => 4]])
        ->and(collect($dashboard['recently_reviewed'])->pluck('status')->all())->toBe(['Rejected']);
});

test('the dashboard is empty but well-formed when there are no submissions', function () {
    $admin = globalSubIndexAdmin('EMP-GSI-DB-ADM7');

    $dashboard = globalSubIndexDashboard($admin);

    // JSON drops the ".0" of a whole percentage, so the totals are compared loosely.
    expect($dashboard['totals'])->toEqual(['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'approval_rate' => 0.0])
        ->and($dashboard['attention'])->toBe(['pending' => 0, 'late' => 0, 'oldest_pending_days' => null, 'oldest_pending_submitted_at' => null])
        ->and($dashboard['programs'])->toBe([])
        ->and($dashboard['regions'])->toBe([])
        ->and($dashboard['recently_reviewed'])->toBe([]);
});
