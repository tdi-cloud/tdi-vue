<?php

use App\Models\ProgramRegistration;
use App\Models\RegistrationForm;
use App\Models\RegistrationQuestion;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const REG_EXPORT_FIXED_COLUMNS = [
    'Status', 'Source', 'Submitted At', 'Reviewed By', 'Reviewed At',
    'EMPCODE', 'Last Name', 'First Name', 'MI', 'Position', 'Salary Grade', 'Plantilla Status', 'Sex', 'Region', 'Office',
    'Office/Division', 'Location', 'Section', 'Unit', 'Email', 'Contact Number', 'Remarks',
];

function regExportUser(string $empcode, string $access = 'admin', ?string $name = null): User
{
    return User::factory()->create(['empcode' => $empcode, 'access' => $access, 'name' => $name ?? "User {$empcode}"]);
}

/**
 * The CSV as rows of cells, read the way a spreadsheet would (so answers with line breaks stay in one cell).
 *
 * @return list<list<string>>
 */
function regExportRows(TestResponse $response): array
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
 */
function regExportCell(array $headers, array $row, string $header): string
{
    $column = array_search($header, $headers, true);

    expect($column)->not->toBeFalse("The CSV has no \"{$header}\" column.");

    return $row[$column];
}

/**
 * @param  array<int, string|list<string>|null>  $values  question id => answer
 * @return list<array{question_id: int, label: string, type: string, value: mixed}>
 */
function regExportAnswers(array $values): array
{
    return collect($values)->map(function ($value, int $questionId) {
        $question = RegistrationQuestion::findOrFail($questionId);

        return ['question_id' => $question->id, 'label' => $question->label, 'type' => $question->type, 'value' => $value];
    })->values()->all();
}

test('any admin can download the registrations as a CSV with one column per question', function () {
    $this->freezeTime();
    $form = RegistrationForm::factory()->create();
    RegistrationQuestion::factory()->for($form, 'form')->create(['label' => 'Any dietary restrictions?', 'sort_order' => 2]);
    RegistrationQuestion::factory()->for($form, 'form')
        ->choice(RegistrationQuestion::TYPE_CHECKBOX, ['Day 1', 'Day 2'])
        ->create(['label' => 'Which days will you attend?', 'sort_order' => 1]);
    ProgramRegistration::factory()->forForm($form)->create();

    $response = $this->actingAs(regExportUser('ADM-EXP-01'))->get(route('batches.registration.export', $form->batch));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload(Str::slug($form->batch->program_code).'-batch-1-registrations-'.now()->format('Ymd-His').'.csv');

    expect($response->streamedContent())->toStartWith("\xEF\xBB\xBF");

    $rows = regExportRows($response);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toBe([...REG_EXPORT_FIXED_COLUMNS, 'Which days will you attend?', 'Any dietary restrictions?']);
});

test('each row has the registrant details and answers, in the same order as the review table', function () {
    $form = RegistrationForm::factory()->create();
    $days = RegistrationQuestion::factory()->for($form, 'form')
        ->choice(RegistrationQuestion::TYPE_CHECKBOX, ['Day 1', 'Day 2', 'Day 3'])
        ->create(['label' => 'Which days will you attend?', 'sort_order' => 1]);
    $diet = RegistrationQuestion::factory()->for($form, 'form')->create(['label' => 'Any dietary restrictions?', 'sort_order' => 2]);
    regExportUser('ADM-EXP-REV', name: 'Ana Reviewer');

    ProgramRegistration::factory()->forForm($form)->rejected()->create([
        'empcode' => 'EMP-EXP-REJ',
        'reviewed_by' => 'ADM-GONE',
        'created_at' => now()->subDays(5),
    ]);
    ProgramRegistration::factory()->forForm($form)->approved()->create([
        'empcode' => 'EMP-EXP-APR',
        'lastname' => 'Peña',
        'firstname' => 'José',
        'mi' => 'C',
        'position' => 'Training Specialist II',
        'sg' => '15',
        'plantilla_status' => 'Permanent',
        'sex' => 'M',
        'region' => 'Region IV-A',
        'office' => 'Provincial Office',
        'office_division' => 'Batangas PO',
        'location' => 'Batangas City',
        'section' => 'Training',
        'unit' => 'Unit B',
        'email' => 'jose.pena@example.com',
        'contact_number' => '09171234567',
        'custom_answers' => regExportAnswers([$days->id => ['Day 1', 'Other: Day 0 orientation'], $diet->id => null]),
        'reviewed_by' => 'ADM-EXP-REV',
        'reviewed_at' => '2026-03-02 14:05:09',
        'created_at' => '2026-03-01 09:30:00',
    ]);
    ProgramRegistration::factory()->forForm($form)->create(['empcode' => 'EMP-EXP-NEW', 'created_at' => now()->subDay()]);
    ProgramRegistration::factory()->forForm($form)->create(['empcode' => 'EMP-EXP-OLD', 'created_at' => now()->subDays(3)]);

    $rows = regExportRows($this->actingAs(regExportUser('ADM-EXP-02'))->get(route('batches.registration.export', $form->batch)));
    [$headers] = $rows;
    $byEmpcode = collect(array_slice($rows, 1))->keyBy(fn (array $row) => regExportCell($headers, $row, 'EMPCODE'));

    expect($byEmpcode->keys()->all())->toBe(['EMP-EXP-OLD', 'EMP-EXP-NEW', 'EMP-EXP-APR', 'EMP-EXP-REJ'])
        ->and($byEmpcode['EMP-EXP-APR'])->toBe([
            'Approved', 'Manual', '2026-03-01 09:30:00', 'Ana Reviewer', '2026-03-02 14:05:09',
            'EMP-EXP-APR', 'Peña', 'José', 'C', 'Training Specialist II', '15', 'Permanent', 'M', 'Region IV-A', 'Provincial Office',
            'Batangas PO', 'Batangas City', 'Training', 'Unit B', 'jose.pena@example.com', '09171234567', '',
            'Day 1; Other: Day 0 orientation', '',
        ])
        ->and(regExportCell($headers, $byEmpcode['EMP-EXP-REJ'], 'Status'))->toBe('Rejected')
        ->and(regExportCell($headers, $byEmpcode['EMP-EXP-REJ'], 'Reviewed By'))->toBe('ADM-GONE')
        ->and(regExportCell($headers, $byEmpcode['EMP-EXP-REJ'], 'Remarks'))->toBe('Not eligible for this batch.')
        ->and(regExportCell($headers, $byEmpcode['EMP-EXP-OLD'], 'Status'))->toBe('Pending')
        ->and(regExportCell($headers, $byEmpcode['EMP-EXP-OLD'], 'Reviewed By'))->toBe('')
        ->and(regExportCell($headers, $byEmpcode['EMP-EXP-OLD'], 'Which days will you attend?'))->toBe('');
});

test('answers to a deleted question still get a column, after the current questions', function () {
    $form = RegistrationForm::factory()->create();
    $removed = RegistrationQuestion::factory()->for($form, 'form')->create(['label' => 'Preferred shirt size?', 'sort_order' => 1]);
    $kept = RegistrationQuestion::factory()->for($form, 'form')->create(['label' => 'Any dietary restrictions?', 'sort_order' => 2]);
    ProgramRegistration::factory()->forForm($form)->create([
        'empcode' => 'EMP-EXP-DEL',
        'custom_answers' => regExportAnswers([$removed->id => 'Large', $kept->id => 'Vegetarian']),
    ]);
    $removed->delete();

    $rows = regExportRows($this->actingAs(regExportUser('ADM-EXP-03'))->get(route('batches.registration.export', $form->batch)));

    expect($rows[0])->toBe([...REG_EXPORT_FIXED_COLUMNS, 'Any dietary restrictions?', 'Preferred shirt size? (removed)'])
        ->and(array_slice($rows[1], -2))->toBe(['Vegetarian', 'Large']);
});

test('a batch without a registration form has nothing to download', function () {
    $form = RegistrationForm::factory()->create();
    $batch = $form->batch;
    $form->delete();

    $this->actingAs(regExportUser('ADM-EXP-04'))->get(route('batches.registration.export', $batch))->assertNotFound();
});

test('guests are sent to log in and non-admins cannot download the registrations', function () {
    $form = RegistrationForm::factory()->create();
    ProgramRegistration::factory()->forForm($form)->create();

    $this->get(route('batches.registration.export', $form->batch))->assertRedirect(route('login'));

    $this->actingAs(regExportUser('USR-EXP-01', 'user'))
        ->get(route('batches.registration.export', $form->batch))
        ->assertForbidden();
});

test('a value that a spreadsheet would run as a formula is written as plain text', function () {
    $form = RegistrationForm::factory()->create();
    $question = RegistrationQuestion::factory()->for($form, 'form')->create(['label' => 'Anything else?', 'sort_order' => 1]);
    ProgramRegistration::factory()->forForm($form)->rejected()->create([
        'lastname' => '=HYPERLINK("https://evil.example","Click me")',
        'firstname' => '@SUM(A1:A9)',
        'remarks' => "-2+3\nwas the score",
        'custom_answers' => regExportAnswers([$question->id => '+639171234567']),
    ]);

    $rows = regExportRows($this->actingAs(regExportUser('ADM-EXP-05'))->get(route('batches.registration.export', $form->batch)));
    [$headers, $row] = $rows;

    expect(regExportCell($headers, $row, 'Last Name'))->toBe('\'=HYPERLINK("https://evil.example","Click me")')
        ->and(regExportCell($headers, $row, 'First Name'))->toBe("'@SUM(A1:A9)")
        ->and(regExportCell($headers, $row, 'Remarks'))->toBe("'-2+3\nwas the score")
        ->and(regExportCell($headers, $row, 'Anything else?'))->toBe("'+639171234567")
        ->and(regExportCell($headers, $row, 'Status'))->toBe('Rejected');
});
