<?php

namespace App\Services;

use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Enums\LiturgySourceEnum;
use App\Models\LiturgicalDay;
use App\Traits\WithRichTextSanitizer;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Validation\Rule;

/**
 * Liturgical days as the parish writes them.
 *
 * The admin list and the editor page share one form; what it holds, what it
 * accepts and how its rich-text fields are cleaned is answered here. The
 * readings feed will write through here too, so a fetched day and an entered
 * one are the same row in the same shape.
 */
#[Singleton]
class LiturgyService
{
    use WithRichTextSanitizer;

    /**
     * The columns written in the rich-text editor. Sanitised on save, which is
     * what makes printing them unescaped on the public pages safe.
     */
    public const RICH_COLUMNS = [
        'first_reading_text', 'psalm_text', 'second_reading_text', 'gospel_text',
        'saint_summary', 'saint_prayer', 'reflection',
    ];

    /**
     * @return array<string, mixed>
     */
    public function formDefaults(): array
    {
        return [
            'liturgical_date' => kParishNow()->toDateString(), 'title' => '',
            'day_rank' => LiturgicalRankEnum::WEEKDAY->value, 'liturgical_colour' => LiturgicalColourEnum::GREEN->value,
            'first_reading' => '', 'first_reading_text' => '', 'psalm' => '', 'psalm_text' => '',
            'second_reading' => '', 'second_reading_text' => '', 'gospel' => '', 'gospel_text' => '',
            'saint_name' => '', 'saint_summary' => '', 'saint_image' => null, 'saint_prayer' => '',
            'reflection' => '', 'reflection_author' => '',
            'status' => false,
        ];
    }

    /**
     * Rules for the form. The date is compared by day: a date column comes back
     * from SQLite with a midnight time attached, which a plain unique rule never
     * matches.
     *
     * Past dates are allowed here on purpose. The ordo is entered ahead, but a
     * missed day is filled in afterwards so the archive has no holes.
     */
    public function formRules(?int $ignoreId = null): array
    {
        return [
            'liturgical_date' => ['required', 'date', function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId) {
                if (LiturgicalDay::query()->onDate($value)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
                    $fail(__('This date has already been entered.'));
                }
            }],
            'title' => ['required', 'string', 'max:190'],
            'day_rank' => ['required', Rule::enum(LiturgicalRankEnum::class)],
            'liturgical_colour' => ['required', Rule::enum(LiturgicalColourEnum::class)],
            'first_reading' => ['nullable', 'string', 'max:120'],
            'first_reading_text' => ['nullable', 'string', 'max:20000'],
            'psalm' => ['nullable', 'string', 'max:120'],
            'psalm_text' => ['nullable', 'string', 'max:20000'],
            'second_reading' => ['nullable', 'string', 'max:120'],
            'second_reading_text' => ['nullable', 'string', 'max:20000'],
            'gospel' => ['nullable', 'string', 'max:120'],
            'gospel_text' => ['nullable', 'string', 'max:20000'],
            'saint_name' => ['nullable', 'string', 'max:190'],
            'saint_summary' => ['nullable', 'string', 'max:10000'],
            'saint_image' => ['nullable', 'string', 'max:500'],
            'saint_prayer' => ['nullable', 'string', 'max:5000'],
            'reflection' => ['nullable', 'string', 'max:20000'],
            'reflection_author' => ['nullable', 'string', 'max:190'],
            'status' => ['boolean'],
        ];
    }

    /**
     * Clean the rich-text columns of a filled, unsaved day, and mark it the
     * parish's own: whatever a feed put there, a person has now saved it.
     */
    public function prepare(LiturgicalDay $day): void
    {
        foreach (self::RICH_COLUMNS as $column) {
            $day->{$column} = filled($day->{$column}) ? $this->sanitize($day->{$column}) : null;
        }

        $day->content_source = LiturgySourceEnum::MANUAL;
    }
}
