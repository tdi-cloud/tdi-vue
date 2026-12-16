<?php

namespace App\Http\Controllers;

use App\Models\PublicForm;
use App\Models\PublicFormQuestion;
use App\Models\PublicFormResponse;
use App\Models\PublicFormSection;
use App\Models\SiteImage;
use App\Support\FlashMessage;
use App\Support\LiteMode;
use App\Support\PublicForms\PublicFormConfirmation;
use App\Support\PublicForms\PublicFormDashboard;
use App\Support\PublicForms\PublicFormDefinition;
use App\Support\PublicForms\PublicFormNonRespondents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin side of the public forms: the list of forms (and creating new ones),
 * and for each form its responses (list, delete, resend the confirmation email,
 * CSV per region), the employees who have not answered yet (list, CSV export),
 * its question editor (see
 * PublicFormEditorController) and its settings: public link, title and
 * description, open/close, background picture and header picture.
 */
class PublicFormAdminController extends Controller
{
    public const TABS = ['dashboard', 'responses', 'not-responded', 'questions', 'settings'];

    // GET /public-forms
    public function index(): Response
    {
        $forms = PublicForm::query()->withCount('questions')->with('creator:id,name')->latest()->latest('id')->get();

        $totals = PublicFormResponse::whereIn('form_slug', $forms->pluck('slug'))
            ->selectRaw('form_slug, COUNT(*) as total, MAX(created_at) as latest_at')
            ->groupBy('form_slug')
            ->get()
            ->keyBy('form_slug');

        return Inertia::render('PublicForms/Admin/Index', [
            'forms' => $forms->map(function (PublicForm $form) use ($totals) {
                $total = $totals->get($form->slug);
                $latestAt = $total?->latest_at ? Carbon::parse($total->latest_at) : null;

                return array_merge($this->formData($form, $form->questions_count), [
                    'responses_count' => (int) ($total?->total ?? 0),
                    'latest_response_at' => $latestAt?->format('M j, Y g:i A'),
                    'created_by_name' => $form->creator?->name,
                ]);
            })->values(),
        ]);
    }

    // POST /public-forms
    // A new form starts closed, as a blank form or as a copy of another form's questions.
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'copy_from' => ['nullable', 'integer', Rule::exists('public_forms', 'id')],
        ], [], [
            'copy_from' => 'form to copy',
        ]);

        $source = isset($data['copy_from']) ? PublicForm::with('sections.questions')->find($data['copy_from']) : null;
        $title = trim($data['title']);

        $form = DB::transaction(function () use ($request, $source, $title) {
            $form = PublicForm::create([
                'slug' => PublicForm::uniqueSlugFor($title),
                'title' => $title,
                'kicker' => $source?->kicker,
                'description' => $source?->description,
                'reference_prefix' => PublicForm::referencePrefixFor($title),
                // Closed until an admin has set it up and opens it.
                'is_open' => false,
                'hide_background' => $source !== null && $source->hide_background,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            if ($source === null) {
                $form->sections()->create(['title' => 'Questions', 'sort_order' => 0]);

                return $form;
            }

            foreach ($source->sections as $section) {
                $sectionCopy = $form->sections()->create($section->only(['title', 'step_label', 'description', 'min_salary_grade', 'sort_order']));

                foreach ($section->questions as $question) {
                    PublicFormQuestion::create(array_merge($question->only([
                        'answer_key', 'type', 'question', 'question_fil', 'instruction', 'instruction_fil', 'options',
                        'allow_other', 'other_label', 'other_label_fil', 'is_required', 'rank_count', 'max_choices', 'sort_order',
                    ]), [
                        'public_form_id' => $form->id,
                        'public_form_section_id' => $sectionCopy->id,
                    ]));
                }
            }

            return $form;
        });

        return redirect()->route('public-forms.admin.show', ['slug' => $form->slug, 'tab' => 'questions'])->with('success', FlashMessage::make(
            'Form created',
            "{$form->title} is saved, but not open yet.",
            'Add or change its questions, preview it, then open it in Settings.',
        ));
    }

    // GET /public-forms/{slug}
    public function show(Request $request, string $slug): Response
    {
        $form = PublicForm::findBySlugOrFail($slug);
        $definition = $form->definition();
        $search = trim($request->string('search')->toString());
        $emailNotSent = $request->boolean('email_not_sent');

        $responsesQuery = $this->responsesQuery($slug, $search, $emailNotSent)->latest()->latest('id');

        $perPage = LiteMode::perPage($request, 15);
        $responses = (clone $responsesQuery)->paginate($perPage);

        // The last page can disappear, e.g. after resending or deleting the only response on it.
        if ($responses->currentPage() > $responses->lastPage()) {
            $responses = $responsesQuery->paginate($perPage, page: $responses->lastPage());
        }

        $responses = $responses
            ->withQueryString()
            ->through(function (PublicFormResponse $response) use ($form, $definition) {
                $response->setRelation('form', $form);

                return [
                    'id' => $response->id,
                    'reference' => $response->reference,
                    'empcode' => $response->empcode,
                    'name' => $response->full_name,
                    'email' => $response->email,
                    'position' => $response->employee['position'] ?? null,
                    'office_division' => $response->office_division,
                    'region' => $response->region,
                    'submitted_at' => $response->created_at?->format('M j, Y g:i A'),
                    'confirmation_sent' => $response->confirmation_sent_at !== null,
                    'answers' => $definition->readableAnswers($response->answers ?? [], $response->other_answers ?? []),
                ];
            });

        $total = PublicFormResponse::where('form_slug', $slug)->count();
        $tab = $request->query('tab');
        $dashboardFilters = $this->dashboardFilters($request);
        $nonRespondentFilters = $this->nonRespondentFilters($request);

        return Inertia::render('PublicForms/Admin/Show', [
            'form' => $this->formData($form, count($definition->questions())),
            'sections' => $definition->sections(),
            'editor' => $this->editorData($form),
            'responses' => $responses,
            'filters' => ['search' => $search, 'email_not_sent' => $emailNotSent],
            'stats' => [
                'total' => $total,
                'emails_not_sent' => PublicFormResponse::where('form_slug', $slug)->whereNull('confirmation_sent_at')->count(),
            ],
            // For the CSV download's region picker; not needed when only the list is reloaded.
            'responseRegions' => fn () => $this->responseRegions($slug),
            'defaultBackgroundUrl' => SiteImage::urlFor(PublicForm::DEFAULT_BACKGROUND_KEY),
            // Loaded right after the page, so the other tabs open without waiting for it.
            'dashboard' => Inertia::defer(fn () => (new PublicFormDashboard($form))->summary($dashboardFilters)),
            // Its own group, so it loads alongside the dashboard instead of after it.
            'nonRespondents' => Inertia::defer(
                fn () => (new PublicFormNonRespondents($form))->summary($nonRespondentFilters, LiteMode::perPage($request, 20)),
                'non-respondents',
            ),
            'initialTab' => in_array($tab, self::TABS, true) ? $tab : ($total > 0 ? 'dashboard' : 'questions'),
        ]);
    }

    // PUT /public-forms/{slug}
    public function update(Request $request, string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->withCount('questions')->firstOrFail();

        $data = $request->validate([
            'is_open' => ['required', 'boolean'],
            'closes_at' => ['nullable', 'date'],
        ], [], [
            'is_open' => 'accepting responses',
            'closes_at' => 'closing date',
        ]);

        if ($data['is_open'] && $form->questions_count === 0) {
            throw ValidationException::withMessages([
                'is_open' => 'Add at least one question before opening the form.',
            ]);
        }

        $form->update([
            'is_open' => $data['is_open'],
            'closes_at' => $data['closes_at'] ?? null,
            'updated_by' => $request->user()->id,
        ]);

        $message = match ($form->closedReason()) {
            null => FlashMessage::make('Form is open', "{$form->title} is taking responses".($form->closes_at ? ' until '.$form->closes_at->format('F j, Y g:i A') : '').'.', 'Share the public link with employees.'),
            PublicForm::CLOSED_DEADLINE => FlashMessage::make('Form is closed', "The closing date of {$form->title} has passed, so it no longer takes responses.", 'Set a later closing date to open it again.'),
            default => FlashMessage::make('Form is closed', "{$form->title} no longer takes responses. The answers already sent are kept."),
        };

        return back()->with('success', $message);
    }

    // PUT /public-forms/{slug}/details
    // The title, the short line above it and the description people see.
    public function updateDetails(Request $request, string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'kicker' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ], [], [
            'kicker' => 'text above the title',
        ]);

        $form->update([
            'title' => trim($data['title']),
            'kicker' => $this->nullableText($data['kicker'] ?? null),
            'description' => $this->nullableText($data['description'] ?? null),
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', FlashMessage::make(
            'Title and description saved',
            "The public form now shows \"{$form->title}\". People see the change the next time they open it.",
        ));
    }

    // POST /public-forms/{slug}/background
    // This form's own picture, in place of the site-wide default (Homepage Images).
    public function uploadBackground(Request $request, string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->firstOrFail();

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [], ['image' => 'background picture']);

        $this->deleteBackgroundFile($form);

        // Uploading a picture means they want it shown, even if "No background" was chosen before.
        $form->update([
            'background_image' => $request->file('image')->store(PublicForm::BACKGROUND_DIRECTORY, 'public'),
            'hide_background' => false,
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', FlashMessage::make('Background updated', "People will see the new picture when they open the {$form->title}."));
    }

    // PUT /public-forms/{slug}/background
    // "No background" (a plain light gray page), or showing the picture again.
    public function updateBackground(Request $request, string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'hide_background' => ['required', 'boolean'],
        ]);

        $form->update([
            'hide_background' => $data['hide_background'],
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', $data['hide_background']
            ? FlashMessage::make('Background removed', "The {$form->title} now shows on a plain light gray page.")
            : FlashMessage::make('Background shown', "The {$form->title} shows its background picture again."));
    }

    // DELETE /public-forms/{slug}/background
    public function destroyBackground(Request $request, string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->firstOrFail();

        $this->deleteBackgroundFile($form);
        // Back to the site default, which also undoes "No background".
        $form->update(['background_image' => null, 'hide_background' => false, 'updated_by' => $request->user()->id]);

        return back()->with('success', FlashMessage::make('Background reset', "The {$form->title} now uses the site-wide default picture from Homepage Images."));
    }

    // POST /public-forms/{slug}/header-image
    // A wide banner picture shown above the title and description; separate from the background.
    public function uploadHeaderImage(Request $request, string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->firstOrFail();

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [], ['image' => 'header picture']);

        // Stored first, so the old picture is only deleted once the new one is saved.
        $path = $request->file('image')->store(PublicForm::HEADER_IMAGE_DIRECTORY, 'public');
        $this->deleteHeaderImageFile($form);

        $form->update([
            'header_image' => $path,
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('success', FlashMessage::make('Header picture updated', "People will see the new picture above the title of the {$form->title}."));
    }

    // DELETE /public-forms/{slug}/header-image
    public function destroyHeaderImage(Request $request, string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->firstOrFail();

        $this->deleteHeaderImageFile($form);
        $form->update(['header_image' => null, 'updated_by' => $request->user()->id]);

        return back()->with('success', FlashMessage::make('Header picture removed', "The {$form->title} now starts with its title and description."));
    }

    // DELETE /public-forms/{slug}
    // Only a form without responses can be deleted; one with responses can be closed instead.
    public function destroy(string $slug): RedirectResponse
    {
        $form = PublicForm::where('slug', $slug)->withCount('responses')->firstOrFail();

        if ($form->responses_count > 0) {
            return back()->with('error', FlashMessage::make(
                "This form can't be deleted",
                "{$form->title} has {$form->responses_count} ".Str::plural('response', $form->responses_count).'. Close it instead, or delete its responses first.',
            ));
        }

        $this->deleteBackgroundFile($form);
        $this->deleteHeaderImageFile($form);
        $form->delete();

        return redirect()->route('public-forms.admin.index')->with('success', FlashMessage::make('Form deleted', "{$form->title} and its questions were deleted. Its link no longer works."));
    }

    // DELETE /public-forms/{slug}/responses/{publicFormResponse}
    // e.g. a test answer before the form is shared; the employee can then answer again.
    public function destroyResponse(string $slug, PublicFormResponse $publicFormResponse): RedirectResponse
    {
        abort_unless($publicFormResponse->form_slug === $slug, 404);

        $publicFormResponse->delete();

        return back()->with('success', FlashMessage::make('Response deleted', "{$publicFormResponse->full_name}'s answers were deleted, so they can answer the form again."));
    }

    // POST /public-forms/{slug}/responses/{publicFormResponse}/resend-confirmation
    // For a confirmation email that didn't go out, e.g. while the mail server was down.
    public function resendConfirmation(PublicFormConfirmation $confirmation, string $slug, PublicFormResponse $publicFormResponse): RedirectResponse
    {
        abort_unless($publicFormResponse->form_slug === $slug, 404);

        // e.g. another admin resent it first; the employee shouldn't get it twice.
        if ($publicFormResponse->confirmation_sent_at !== null) {
            return back()->with('error', FlashMessage::make(
                'Email already sent',
                "{$publicFormResponse->full_name} already got the confirmation email, so it was not sent again.",
            ));
        }

        $form = PublicForm::findBySlugOrFail($slug);
        $publicFormResponse->setRelation('form', $form);

        if (! $confirmation->send($publicFormResponse, $form->definition())) {
            return back()->with('error', FlashMessage::make(
                "The email didn't go out",
                "We could not email {$publicFormResponse->full_name} at {$publicFormResponse->email}. Their answers are still saved.",
                'Check the mail settings of the server, then try again.',
            ));
        }

        return back()->with('success', FlashMessage::make(
            'Confirmation email sent',
            "{$publicFormResponse->full_name} was emailed their reference number and answers at {$publicFormResponse->email}.",
        ));
    }

    // POST /public-forms/{slug}/responses/resend-confirmations
    // "Resend All": one small batch of the unsent emails in the list (with its search).
    // The page repeats this until nothing is left, so it needs no queue worker.
    public function resendConfirmations(Request $request, PublicFormConfirmation $confirmation, string $slug): JsonResponse
    {
        $form = PublicForm::findBySlugOrFail($slug);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        // One batch at a time per form, so two admins can't email the same person twice.
        $lock = Cache::lock("public-form-resend:{$form->id}", 120);
        abort_unless($lock->get(), 409, 'Another admin is resending these emails right now. Wait for them to finish, then check the list again.');

        try {
            return response()->json($confirmation->sendBatch(
                $this->responsesQuery($slug, trim($data['search'] ?? ''), emailNotSent: true),
                $form,
                (int) ($data['after_id'] ?? 0),
            ));
        } finally {
            $lock->release();
        }
    }

    // GET /public-forms/{slug}/export
    // Every response, or only the ones from the regions picked (?regions[]=NCR&regions[]=...).
    public function export(Request $request, string $slug): StreamedResponse
    {
        $form = PublicForm::findBySlugOrFail($slug);
        $definition = $form->definition();
        $regions = $this->exportRegions($request);
        $filename = Str::slug($form->title).'-responses-'.$this->regionsFilenamePart($regions).now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($form, $definition, $regions) {
            $out = fopen('php://output', 'w');

            // BOM so Excel opens the Filipino and accented characters correctly
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_merge([
                'Reference', 'Submitted At', 'EMPCODE', 'Name', 'Position', 'Salary Grade', 'Plantilla Status',
                'Sex', 'Region', 'Office', 'Office/Division', 'Email', 'Confirmation Email Sent',
            ], $definition->exportHeaders()));

            PublicFormResponse::where('form_slug', $form->slug)->inRegions($regions)->chunkById(500, function ($responses) use ($out, $form, $definition) {
                foreach ($responses as $response) {
                    $response->setRelation('form', $form);
                    $employee = $response->employee ?? [];

                    fputcsv($out, array_merge([
                        $response->reference,
                        $response->created_at?->format('Y-m-d H:i:s'),
                        $response->empcode,
                        $response->full_name,
                        $employee['position'] ?? '',
                        $employee['sg'] ?? '',
                        $employee['plantilla_status'] ?? '',
                        $employee['sex'] ?? '',
                        $response->region,
                        $employee['office'] ?? '',
                        $response->office_division,
                        $response->email,
                        $response->confirmation_sent_at ? 'Yes' : 'No',
                    ], $definition->exportCells($response->answers ?? [], $response->other_answers ?? [])));
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    // GET /public-forms/{slug}/not-responded/export
    // The employees who have not answered, with the same search and filters as the Not Yet Responded tab.
    public function exportNonRespondents(Request $request, string $slug): StreamedResponse
    {
        $form = PublicForm::findBySlugOrFail($slug);
        $nonRespondents = new PublicFormNonRespondents($form);
        $filters = $this->nonRespondentFilters($request);
        $filename = Str::slug($form->title).'-not-yet-responded-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($nonRespondents, $filters) {
            $out = fopen('php://output', 'w');

            // BOM so Excel opens the Filipino and accented characters correctly
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['EMPCODE', 'Name', 'Position', 'Salary Grade', 'Plantilla Status', 'Sex', 'Region', 'Office', 'Office/Division', 'Email']);

            foreach ($nonRespondents->query($filters)->cursor() as $employee) {
                fputcsv($out, [
                    $employee->EMPCODE,
                    $employee->name,
                    $employee->POSITION,
                    $employee->SG,
                    $employee->getAttribute('PLANTILLA STATUS'),
                    $employee->SEX,
                    $employee->REGION,
                    $employee->OFFICE,
                    $employee->getAttribute('OFFICE/DIVISION'),
                    $employee->getAttribute('user_email'),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(PublicForm $form, int $questionCount): array
    {
        return array_merge($form->toPublicArray($questionCount), [
            'id' => $form->id,
            'public_url' => route('public-forms.show', $form->slug),
            'preview_url' => route('public-forms.show', ['slug' => $form->slug, 'preview' => 1]),
            'question_count' => $questionCount,
            'is_open' => $form->is_open,
            'closes_at' => $form->closes_at?->format('Y-m-d\TH:i'),
            'background_image_url' => $form->customBackgroundUrl(),
            'hide_background' => $form->hide_background,
            'header_image_url' => $form->headerImageUrl(),
        ]);
    }

    /**
     * The regions that have responses and how many each has, for the CSV
     * download's region picker. Responses without a region come last.
     *
     * @return list<array{value: string, label: string, count: int}>
     */
    private function responseRegions(string $slug): array
    {
        $counts = PublicFormResponse::where('form_slug', $slug)
            ->selectRaw('region, COUNT(*) as responses_count')
            ->groupBy('region')
            ->orderBy('region')
            ->get();

        [$withoutRegion, $withRegion] = $counts->partition(fn (PublicFormResponse $row) => blank($row->region));

        $regions = $withRegion->map(fn (PublicFormResponse $row) => [
            'value' => $row->region,
            'label' => $row->region,
            'count' => (int) $row->responses_count,
        ])->values()->all();

        if ($withoutRegion->isNotEmpty()) {
            $regions[] = [
                'value' => PublicFormResponse::NO_REGION,
                'label' => 'Not stated',
                'count' => (int) $withoutRegion->sum('responses_count'),
            ];
        }

        return $regions;
    }

    /**
     * The regions picked for the CSV download; an empty list means all of them.
     *
     * @return list<string>
     */
    private function exportRegions(Request $request): array
    {
        return collect(Arr::wrap($request->query('regions')))
            ->filter(fn (mixed $region) => is_string($region) && trim($region) !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Names the regions in the CSV's filename: nothing for all regions, the
     * region itself for one, or how many there are ("3-regions-").
     *
     * @param  list<string>  $regions
     */
    private function regionsFilenamePart(array $regions): string
    {
        return match (count($regions)) {
            0 => '',
            1 => ($regions[0] === PublicFormResponse::NO_REGION ? 'no-region' : Str::slug(Str::limit($regions[0], 60, ''))).'-',
            default => count($regions).'-regions-',
        };
    }

    /**
     * Sections and questions with everything the question editor needs.
     *
     * @return array<string, mixed>
     */
    private function editorData(PublicForm $form): array
    {
        return [
            'sections' => $form->sections->map(fn (PublicFormSection $section) => [
                'id' => $section->id,
                'title' => $section->title,
                'step_label' => $section->step_label,
                'description' => $section->description,
                'min_salary_grade' => $section->min_salary_grade,
                'audience' => $section->audienceLabel(),
                'questions' => $section->questions->map(fn (PublicFormQuestion $question) => [
                    'id' => $question->id,
                    'section_id' => $question->public_form_section_id,
                    'type' => $question->type,
                    'question' => $question->question,
                    'question_fil' => $question->question_fil,
                    'instruction' => $question->instruction,
                    'instruction_fil' => $question->instruction_fil,
                    'options' => $question->normalizedOptions(),
                    'allow_other' => $question->allow_other,
                    'other_label' => $question->other_label,
                    'other_label_fil' => $question->other_label_fil,
                    'required' => $question->is_required,
                    'rank' => $question->rank_count,
                    'max' => $question->max_choices,
                ])->values(),
            ])->values(),
            'removed_count' => PublicFormQuestion::onlyTrashed()->where('public_form_id', $form->id)->count(),
            'other_value' => PublicFormDefinition::OTHER_VALUE,
        ];
    }

    /**
     * The Dashboard filters from the query string. A blank or malformed value
     * (e.g. a hand-edited date) is ignored rather than refused, since this is
     * a page link, not a form.
     *
     * @return array{region: string|null, office: string|null, from: string|null, to: string|null}
     */
    private function dashboardFilters(Request $request): array
    {
        $date = function (string $key) use ($request): ?string {
            $value = trim($request->string($key)->toString());

            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
                return null;
            }

            return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
        };

        $filters = [
            'region' => $this->nullableText($request->string('region')->limit(100, '')->toString()),
            'office' => $this->nullableText($request->string('office')->limit(150, '')->toString()),
            'from' => $date('from'),
            'to' => $date('to'),
        ];

        // A range picked backwards still means the days between the two dates.
        if ($filters['from'] !== null && $filters['to'] !== null && $filters['from'] > $filters['to']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }

        return $filters;
    }

    /**
     * The form's responses that match the Responses tab's search and filter.
     *
     * @return Builder<PublicFormResponse>
     */
    private function responsesQuery(string $slug, string $search, bool $emailNotSent): Builder
    {
        return PublicFormResponse::where('form_slug', $slug)
            ->when($emailNotSent, fn (Builder $query) => $query->whereNull('confirmation_sent_at'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $inner) use ($search) {
                    $inner->where('full_name', 'like', "%{$search}%")
                        ->orWhere('empcode', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('office_division', 'like', "%{$search}%")
                        ->orWhere('region', 'like', "%{$search}%");
                });
            });
    }

    /**
     * The Not Yet Responded tab's search and filters from the query string,
     * kept apart from the Responses search and the Dashboard filters.
     *
     * @return array{search: string|null, region: string|null, office: string|null}
     */
    private function nonRespondentFilters(Request $request): array
    {
        return [
            'search' => $this->nullableText($request->string('nr_search')->limit(100, '')->toString()),
            'region' => $this->nullableText($request->string('nr_region')->limit(100, '')->toString()),
            'office' => $this->nullableText($request->string('nr_office')->limit(150, '')->toString()),
        ];
    }

    private function nullableText(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function deleteBackgroundFile(PublicForm $form): void
    {
        if ($form->background_image && Storage::disk('public')->exists($form->background_image)) {
            Storage::disk('public')->delete($form->background_image);
        }
    }

    private function deleteHeaderImageFile(PublicForm $form): void
    {
        if ($form->header_image && Storage::disk('public')->exists($form->header_image)) {
            Storage::disk('public')->delete($form->header_image);
        }
    }
}
