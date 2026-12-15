<?php

namespace App\Support\PublicForms;

use App\Models\Employee;
use App\Models\PublicForm;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The employees in the employee list who have not answered a public form yet,
 * for the "Not Yet Responded" tab and its CSV.
 *
 * Matched by EMPCODE against HR's current employee list, so someone who
 * answered and has since left is not counted, and a new hire shows up as
 * not yet responded.
 *
 * @phpstan-type Filters array{search: string|null, region: string|null, office: string|null}
 * @phpstan-type EmployeeRow array{empcode: string, name: string, position: string|null, office_division: string|null, region: string|null, email: string|null}
 */
final class PublicFormNonRespondents
{
    /** The page number's query string key, apart from the Responses list's "page". */
    public const PAGE_NAME = 'nr_page';

    public function __construct(private readonly PublicForm $form) {}

    /**
     * The counts for the region and office/division picked (the search only
     * narrows the list), and one page of the employees who have not answered.
     *
     * @param  Filters  $filters
     * @return array{
     *     filters: Filters,
     *     filter_options: array{regions: list<string>, offices: list<string>},
     *     totals: array{employees: int, responded: int, not_responded: int},
     *     employees: LengthAwarePaginator<int, EmployeeRow>,
     * }
     */
    public function summary(array $filters, int $perPage): array
    {
        $employees = $this->employeesInScope($filters)->count();
        $notResponded = $this->withoutResponse($this->employeesInScope($filters))->count();

        return [
            'filters' => $filters,
            'filter_options' => $this->filterOptions($filters['region']),
            'totals' => [
                'employees' => $employees,
                'responded' => $employees - $notResponded,
                'not_responded' => $notResponded,
            ],
            'employees' => $this->query($filters)
                ->paginate($perPage, pageName: self::PAGE_NAME)
                ->withQueryString()
                ->through(fn (Employee $employee) => $this->row($employee)),
        ];
    }

    /**
     * The employees who have not answered and match the filters, by region,
     * then office/division, then name. Each has `user_email`: the email of
     * their account, if they have one.
     *
     * @param  Filters  $filters
     * @return Builder<Employee>
     */
    public function query(array $filters): Builder
    {
        return $this->withoutResponse($this->employeesInScope($filters))
            ->when($filters['search'], function (Builder $query, string $search) {
                foreach (preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $query->where(function (Builder $inner) use ($word) {
                        $inner->where('LASTNAME', 'like', "%{$word}%")
                            ->orWhere('FIRSTNAME', 'like', "%{$word}%")
                            ->orWhere('EMPCODE', 'like', "%{$word}%");
                    });
                }
            })
            ->select('employees.*')
            ->addSelect(['user_email' => User::select('email')->whereColumn('users.empcode', 'employees.EMPCODE')->limit(1)])
            ->orderBy('REGION')
            ->orderBy('OFFICE/DIVISION')
            ->orderBy('LASTNAME')
            ->orderBy('FIRSTNAME')
            ->orderBy('id');
    }

    /**
     * @return EmployeeRow
     */
    public function row(Employee $employee): array
    {
        return [
            'empcode' => $employee->EMPCODE,
            'name' => $employee->name,
            'position' => $this->text($employee->POSITION),
            'office_division' => $this->text($employee->getAttribute('OFFICE/DIVISION')),
            'region' => $this->text($employee->REGION),
            'email' => $this->text($employee->getAttribute('user_email')),
        ];
    }

    /**
     * Everyone in the employee list (with an EMPCODE) in the region and
     * office/division picked.
     *
     * @param  Filters  $filters
     * @return Builder<Employee>
     */
    private function employeesInScope(array $filters): Builder
    {
        return Employee::query()
            ->whereNotNull('EMPCODE')
            ->where('EMPCODE', '!=', '')
            ->when($filters['region'], fn (Builder $query, string $region) => $query->where('REGION', $region))
            ->when($filters['office'], fn (Builder $query, string $office) => $query->where('OFFICE/DIVISION', $office));
    }

    /**
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    private function withoutResponse(Builder $query): Builder
    {
        return $query->whereNotExists(function (QueryBuilder $responses) {
            $responses->selectRaw('1')
                ->from('public_form_responses')
                ->where('public_form_responses.form_slug', $this->form->slug)
                ->whereColumn('public_form_responses.empcode', 'employees.EMPCODE');
        });
    }

    /**
     * Every region in the employee list, and the offices/divisions of the
     * region picked (or of every region), for the filter lists.
     *
     * @return array{regions: list<string>, offices: list<string>}
     */
    private function filterOptions(?string $region): array
    {
        $distinct = fn (string $column, ?string $inRegion = null): array => Employee::query()
            ->when($inRegion, fn (Builder $query, string $value) => $query->where('REGION', $value))
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->values()
            ->all();

        return ['regions' => $distinct('REGION'), 'offices' => $distinct('OFFICE/DIVISION', $region)];
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
