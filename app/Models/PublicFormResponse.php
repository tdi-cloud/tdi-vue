<?php

namespace App\Models;

use Database\Factories\PublicFormResponseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's answers to a public form.
 *
 * Linked by EMPCODE, with the employee's details copied in (`employee`),
 * because HR empties and re-imports the employees table every month.
 *
 * `answers` holds option values (see the form's definition), keyed by
 * question; a picked "Other" is stored as the marker value, with the typed
 * text in `other_answers` under the same key.
 */
class PublicFormResponse extends Model
{
    /** @use HasFactory<PublicFormResponseFactory> */
    use HasFactory;

    /** Stands for "no region on record" where regions are picked, e.g. in the CSV download. */
    public const NO_REGION = '__none__';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_slug',
        'empcode',
        'full_name',
        'email',
        'region',
        'office_division',
        'employee',
        'answers',
        'other_answers',
        'confirmation_sent_at',
        'ip_address',
        'user_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'employee' => 'array',
            'answers' => 'array',
            'other_answers' => 'array',
            'confirmation_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PublicForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(PublicForm::class, 'form_slug', 'slug');
    }

    /**
     * Only the responses from these regions (NO_REGION for the ones without a
     * region on record); an empty list means every region.
     *
     * @param  Builder<PublicFormResponse>  $query
     * @param  list<string>  $regions
     */
    public function scopeInRegions(Builder $query, array $regions): void
    {
        if ($regions === []) {
            return;
        }

        $query->where(function (Builder $inner) use ($regions) {
            $inner->whereIn('region', array_values(array_diff($regions, [self::NO_REGION])));

            if (in_array(self::NO_REGION, $regions, true)) {
                $inner->orWhereNull('region')->orWhere('region', '');
            }
        });
    }

    /**
     * Reference number shown to the employee and in the confirmation email,
     * e.g. "LDS-000042".
     */
    protected function reference(): Attribute
    {
        return Attribute::make(
            get: fn (): string => sprintf('%s-%06d', $this->form?->referencePrefix() ?? 'PF', $this->id),
        );
    }
}
