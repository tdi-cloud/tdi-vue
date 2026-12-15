<?php

use App\Models\Employee;
use App\Models\PublicForm;
use App\Models\PublicFormResponse;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/** The Learning and Development Survey, added by a migration. */
const NR_FORM = 'ld-survey-2026';

function nrAdmin(string $access = 'admin'): User
{
    return User::factory()->create(['access' => $access]);
}

function nrEmployee(string $empcode, string $firstname, string $lastname, string $region, string $officeDivision): Employee
{
    $employee = (new Employee)->forceFill([
        'EMPCODE' => $empcode,
        'OFFICE/DIVISION' => $officeDivision,
        'LASTNAME' => $lastname,
        'FIRSTNAME' => $firstname,
        'MI' => '',
        'POSITION' => 'Training Specialist I',
        'SG' => '11',
        'PLANTILLA STATUS' => 'Permanent',
        'SEX' => 'F',
        'REGION' => $region,
        'OFFICE' => 'Regional Office',
        'LOCATION' => 'Main',
        'SECTION' => 'Training',
        'UNIT' => 'Unit A',
    ]);
    $employee->save();

    return $employee;
}

/**
 * Four employees: two in NCR and two in Region VII. Only Dan Dela Cruz has answered the survey.
 */
function nrEmployeeList(): void
{
    nrEmployee('EMP-NR-1', 'Ana', 'Santos', 'NCR', 'Training Division');
    nrEmployee('EMP-NR-2', 'Ben', 'Reyes', 'NCR', 'Planning Division');
    nrEmployee('EMP-NR-3', 'Carla', 'Cruz', 'Region VII', 'Cebu PO');
    nrEmployee('EMP-NR-4', 'Dan', 'Dela Cruz', 'Region VII', 'Bohol PO');

    User::factory()->create(['empcode' => 'EMP-NR-1', 'email' => 'ana.santos@example.com', 'access' => 'user']);

    PublicFormResponse::factory()->create(['form_slug' => NR_FORM, 'empcode' => 'EMP-NR-4']);
}

/**
 * The deferred Not Yet Responded data of the survey's admin page.
 *
 * @param  array<string, string>  $query
 * @return array<string, mixed>
 */
function nrData(array $query = []): array
{
    $data = null;

    test()->actingAs(nrAdmin())
        ->get(route('public-forms.admin.show', ['slug' => NR_FORM, ...$query]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$data) {
            $page->missing('nonRespondents')
                ->loadDeferredProps('non-respondents', function (Assert $reload) use (&$data) {
                    $data = $reload->toArray()['props']['nonRespondents'];
                });
        });

    return $data;
}

test('the Not Yet Responded tab lists everyone in the employee list without a response, with the counts', function () {
    nrEmployeeList();

    // An answer to another form doesn't count for this one.
    PublicFormResponse::factory()->create(['form_slug' => PublicForm::factory()->create()->slug, 'empcode' => 'EMP-NR-2']);
    // Someone who answered but is no longer in the employee list isn't counted.
    PublicFormResponse::factory()->create(['form_slug' => NR_FORM, 'empcode' => 'EMP-GONE']);

    $this->actingAs(nrAdmin())
        ->get(route('public-forms.admin.show', ['slug' => NR_FORM, 'tab' => 'not-responded']))
        ->assertInertia(fn (Assert $page) => $page->where('initialTab', 'not-responded'));

    $data = nrData();

    expect($data['totals'])->toBe(['employees' => 4, 'responded' => 1, 'not_responded' => 3])
        ->and($data['filters'])->toBe(['search' => null, 'region' => null, 'office' => null])
        ->and($data['filter_options'])->toBe([
            'regions' => ['NCR', 'Region VII'],
            'offices' => ['Bohol PO', 'Cebu PO', 'Planning Division', 'Training Division'],
        ])
        // By region, then office/division, then name
        ->and(array_column($data['employees']['data'], 'empcode'))->toBe(['EMP-NR-2', 'EMP-NR-1', 'EMP-NR-3'])
        ->and($data['employees']['data'][1])->toBe([
            'empcode' => 'EMP-NR-1',
            'name' => 'Ana Santos',
            'position' => 'Training Specialist I',
            'office_division' => 'Training Division',
            'region' => 'NCR',
            'email' => 'ana.santos@example.com',
        ])
        ->and($data['employees']['data'][0]['email'])->toBeNull();
});

test('the list can be narrowed by region, office and a search, while the counts follow only the region and office', function () {
    nrEmployeeList();

    $regionVii = nrData(['nr_region' => 'Region VII']);

    expect($regionVii['totals'])->toBe(['employees' => 2, 'responded' => 1, 'not_responded' => 1])
        ->and($regionVii['filter_options']['offices'])->toBe(['Bohol PO', 'Cebu PO'])
        ->and(array_column($regionVii['employees']['data'], 'empcode'))->toBe(['EMP-NR-3']);

    $searched = nrData(['nr_region' => 'NCR', 'nr_search' => 'santos']);

    expect($searched['totals'])->toBe(['employees' => 2, 'responded' => 0, 'not_responded' => 2])
        ->and($searched['filters'])->toBe(['search' => 'santos', 'region' => 'NCR', 'office' => null])
        ->and(array_column($searched['employees']['data'], 'empcode'))->toBe(['EMP-NR-1']);

    $office = nrData(['nr_office' => 'Planning Division']);

    expect($office['totals'])->toBe(['employees' => 1, 'responded' => 0, 'not_responded' => 1])
        ->and(array_column($office['employees']['data'], 'empcode'))->toBe(['EMP-NR-2']);
});

test('admins can download the employees who have not responded, with the same filters, as a CSV', function () {
    $this->freezeTime();
    nrEmployeeList();

    $response = $this->actingAs(nrAdmin())->get(route('public-forms.admin.non-respondents.export', ['slug' => NR_FORM, 'nr_region' => 'NCR']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload(Str::slug(PublicForm::findBySlugOrFail(NR_FORM)->title).'-not-yet-responded-'.now()->format('Ymd-His').'.csv');

    $content = $response->streamedContent();
    $rows = array_map('str_getcsv', preg_split('/\r?\n/', trim(Str::after($content, "\xEF\xBB\xBF"))));

    expect($content)->toStartWith("\xEF\xBB\xBF")
        ->and($rows)->toBe([
            ['EMPCODE', 'Name', 'Position', 'Salary Grade', 'Plantilla Status', 'Sex', 'Region', 'Office', 'Office/Division', 'Email'],
            ['EMP-NR-2', 'Ben Reyes', 'Training Specialist I', '11', 'Permanent', 'F', 'NCR', 'Regional Office', 'Planning Division', ''],
            ['EMP-NR-1', 'Ana Santos', 'Training Specialist I', '11', 'Permanent', 'F', 'NCR', 'Regional Office', 'Training Division', 'ana.santos@example.com'],
        ]);
});

test('guests are sent to log in, regular users are refused and an unknown form is not found', function () {
    $this->get(route('public-forms.admin.non-respondents.export', NR_FORM))->assertRedirect(route('login'));

    $this->actingAs(nrAdmin('user'))->get(route('public-forms.admin.non-respondents.export', NR_FORM))->assertForbidden();

    $this->actingAs(nrAdmin())->get(route('public-forms.admin.non-respondents.export', 'does-not-exist'))->assertNotFound();
});
