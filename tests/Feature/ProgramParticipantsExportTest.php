<?php

use App\Models\Batch;
use App\Models\Employee;
use App\Models\Participant;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const ALL_PARTICIPANTS_EXPORT_FIXED_COLUMNS = [
    'Program Code', 'Program Title', 'Batch', 'Status', 'Modality', 'Venue', 'Schedule', 'Total Hours',
    '#', 'Employee Name', 'Employee Code', 'Position', 'Office', 'Attendance', 'Hours',
];

function allExportAdmin(string $access = 'admin'): User
{
    return User::factory()->create(['access' => $access]);
}

function allExportProgram(string $title = 'Leadership Bootcamp'): Program
{
    return Program::create([
        'title' => $title,
        'modality' => 'Onsite',
        'pax' => '20',
        'category' => 'Regional',
        'type' => 'ADMIN',
        'initiated' => 'NTTA',
        'cost' => '0',
        'fund' => 'Test',
        'origin' => 'Local',
    ]);
}

function allExportBatch(Program $program, string $name, int $sortOrder, string $venue = 'TDI Training Hall'): Batch
{
    return Batch::create([
        'sort_order' => $sortOrder,
        'program_code' => $program->program_code,
        'batch' => $name,
        'status' => 'Completed',
        'modality' => 'In-person',
        'venue' => $venue,
        'date_start' => '2026-03-03',
        'date_end' => '2026-03-05',
        'time_start' => '08:00',
        'time_end' => '17:00',
        'days' => '3',
        'hours' => '24',
    ]);
}

function allExportRequirement(Batch $batch, string $title): Requirement
{
    return Requirement::create([
        'batch_id' => $batch->id,
        'title' => $title,
        'name' => Requirement::nameFor($title),
        'due_date' => '2026-03-20',
        'is_required' => true,
    ]);
}

function allExportParticipant(Batch $batch, string $empcode, int $sortOrder, string $attendance = 'Pending', float $hours = 0, bool $inEmployeeList = true): Participant
{
    if ($inEmployeeList) {
        (new Employee)->forceFill([
            'EMPCODE' => $empcode,
            'OFFICE/DIVISION' => 'Planning Division',
            'LASTNAME' => 'Cruz',
            'FIRSTNAME' => "Juan {$empcode}",
            'MI' => '',
            'POSITION' => 'Training Specialist I',
            'SG' => '11',
            'PLANTILLA STATUS' => 'Permanent',
            'SEX' => 'M',
            'REGION' => 'CO',
            'OFFICE' => 'Central Office',
            'LOCATION' => 'Main',
            'SECTION' => 'Training',
            'UNIT' => 'Unit A',
        ])->save();
    }

    return Participant::create([
        'sort_order' => $sortOrder,
        'batch_id' => $batch->id,
        'empcode' => $empcode,
        'attendance' => $attendance,
        'hours' => $hours,
        'added_by' => 'system',
    ]);
}

function allExportSubmission(Participant $participant, Requirement $requirement, string $status): Submission
{
    return Submission::create([
        'participant_id' => $participant->id,
        'program_code' => $participant->batch->program_code,
        'batch_id' => $participant->batch_id,
        'requirement_id' => $requirement->id,
        'status' => $status,
        'file_path' => 'submissions/report.pdf',
        'submitted_at' => now(),
    ]);
}

/**
 * The CSV as rows of cells, read the way a spreadsheet would.
 *
 * @return list<list<string>>
 */
function allExportRows(TestResponse $response): array
{
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, Str::after($response->streamedContent(), "\xEF\xBB\xBF"));
    rewind($stream);

    $rows = [];
    while (($row = fgetcsv($stream)) !== false) {
        $rows[] = $row;
    }
    fclose($stream);

    return $rows;
}

/**
 * @param  list<string>  $headers
 * @param  list<string>  $row
 * @return array<string, string>
 */
function allExportCells(array $headers, array $row): array
{
    return array_combine($headers, $row);
}

test('an admin downloads the participants of every batch as one CSV', function () {
    $this->freezeTime();
    $program = allExportProgram();
    $batch = allExportBatch($program, 'Batch 1', 1);
    allExportRequirement($batch, 'TREAP');
    allExportParticipant($batch, 'EMP-ALL-01', 1);

    $response = $this->actingAs(allExportAdmin())->get(route('programs.participants.export', $program));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload(Str::slug($program->program_code.'-all-batches-participants-'.now()->format('Ymd-His')).'.csv');

    expect($response->streamedContent())->toStartWith("\xEF\xBB\xBF")
        ->and(allExportRows($response)[0])->toBe([...ALL_PARTICIPANTS_EXPORT_FIXED_COLUMNS, 'TREAP', 'Generated']);
});

test('rows follow the batch order, then each batch\'s participant order, with a column for every batch\'s requirements', function () {
    $this->freezeTime();
    $program = allExportProgram();

    // Batch 2 is created first so the order comes from sort_order, not from the ids
    $secondBatch = allExportBatch($program, 'Batch 2', 2);
    $secondTreap = allExportRequirement($secondBatch, 'TREAP');
    allExportRequirement($secondBatch, 'TDOR');

    $firstBatch = allExportBatch($program, 'Batch 1', 1);
    $firstTreap = allExportRequirement($firstBatch, 'TREAP');
    $firstReap = allExportRequirement($firstBatch, 'REAP');

    $completed = allExportParticipant($firstBatch, 'EMP-ALL-A', 2, 'Complete', 24);
    $absent = allExportParticipant($firstBatch, 'EMP-ALL-B', 1, 'Absent');
    $notInEmployeeList = allExportParticipant($secondBatch, 'EMP-ALL-C', 1, inEmployeeList: false);

    allExportSubmission($completed, $firstTreap, 'approved');
    allExportSubmission($completed, $firstReap, 'rejected');
    allExportSubmission($absent, $firstTreap, 'pending');
    allExportSubmission($notInEmployeeList, $secondTreap, 'approved');

    // Another program's participants stay out of this program's CSV
    allExportParticipant(allExportBatch(allExportProgram('Other Program'), 'Batch 1', 1), 'EMP-ALL-OTHER', 1);

    $rows = allExportRows($this->actingAs(allExportAdmin())->get(route('programs.participants.export', $program)));
    [$headers] = $rows;
    $cells = array_map(fn (array $row) => allExportCells($headers, $row), array_slice($rows, 1));

    expect($headers)->toBe([...ALL_PARTICIPANTS_EXPORT_FIXED_COLUMNS, 'TREAP', 'REAP', 'TDOR', 'Generated'])
        ->and(array_column($cells, 'Employee Code'))->toBe(['EMP-ALL-B', 'EMP-ALL-A', 'EMP-ALL-C'])
        ->and(array_column($cells, 'Batch'))->toBe(['Batch 1', 'Batch 1', 'Batch 2'])
        ->and(array_column($cells, '#'))->toBe(['1', '2', '1']);

    expect($cells[1])->toMatchArray([
        'Program Code' => $program->program_code,
        'Program Title' => 'Leadership Bootcamp',
        'Status' => 'Completed',
        'Modality' => 'In-person',
        'Venue' => 'TDI Training Hall',
        'Schedule' => 'Mar 3, 2026 - Mar 5, 2026',
        'Total Hours' => '24',
        'Employee Name' => 'Juan EMP-ALL-A Cruz',
        'Position' => 'Training Specialist I',
        'Office' => 'Planning Division',
        'Attendance' => 'Complete',
        'TREAP' => 'Approved',
        'REAP' => 'Rejected',
        'TDOR' => 'N/A',
        'Generated' => now()->format('M j, Y g:i A'),
    ])->and((float) $cells[1]['Hours'])->toBe(24.0);

    expect($cells[0])->toMatchArray([
        'Attendance' => 'Absent',
        'Hours' => '',
        'TREAP' => 'Pending',
        'REAP' => 'No submission',
        'TDOR' => 'N/A',
    ]);

    expect($cells[2])->toMatchArray([
        'Employee Name' => 'EMP-ALL-C',
        'Position' => '',
        'Office' => '',
        'Attendance' => 'Pending',
        'TREAP' => 'Approved',
        'REAP' => 'N/A',
        'TDOR' => 'No submission',
    ]);
});

test('a value that a spreadsheet would run as a formula is written as plain text', function () {
    $program = allExportProgram();
    allExportParticipant(allExportBatch($program, 'Batch 1', 1, '=HYPERLINK("https://evil.example","Click me")'), 'EMP-ALL-F', 1);

    [$headers, $row] = allExportRows($this->actingAs(allExportAdmin())->get(route('programs.participants.export', $program)));

    expect(allExportCells($headers, $row)['Venue'])->toBe('\'=HYPERLINK("https://evil.example","Click me")');
});

test('guests are sent to log in and non-admins cannot download the participants', function () {
    $program = allExportProgram();
    allExportParticipant(allExportBatch($program, 'Batch 1', 1), 'EMP-ALL-G', 1);

    $this->get(route('programs.participants.export', $program))->assertRedirect(route('login'));

    $this->actingAs(allExportAdmin('user'))
        ->get(route('programs.participants.export', $program))
        ->assertForbidden();
});
