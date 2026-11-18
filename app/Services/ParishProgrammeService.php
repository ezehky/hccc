<?php

namespace App\Services;

use App\Enums\ProgrammeGroupEnum;
use App\Enums\ProgrammeRepeatEnum;
use App\Models\Outstation;
use App\Models\ParishProgramme;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The parish programme: what happens regularly besides Mass, and when.
 */
#[Singleton]
class ParishProgrammeService
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function formRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'programme_group' => ['required', Rule::enum(ProgrammeGroupEnum::class)],
            'programme_repeat' => ['required', Rule::enum(ProgrammeRepeatEnum::class)],
            'weekdays' => ['nullable', 'array', 'required_if:form.programme_repeat,weekly'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'month_week' => ['nullable', 'required_if:form.programme_repeat,monthly', Rule::in(array_keys(ProgrammeRepeatEnum::monthWeeks()))],
            'month_weekday' => ['nullable', 'required_if:form.programme_repeat,monthly', 'integer', 'between:0,6'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:form.start_time'],
            'time_note' => ['nullable', 'string', 'max:190'],
            'outstation_id' => ['nullable', 'integer', Rule::exists('outstations', 'id')],
            'venue' => ['nullable', 'string', 'max:190'],
            'audience' => ['nullable', 'string', 'max:190'],
            'note' => ['nullable', 'string', 'max:255'],
            'online_url' => ['nullable', 'url:https,http', 'max:500'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    /**
     * Clear the fields the chosen repeat does not use, so a programme switched
     * from weekly to monthly does not keep last week's days.
     */
    public function tidy(ParishProgramme $programme): void
    {
        $repeat = $programme->programme_repeat instanceof ProgrammeRepeatEnum
            ? $programme->programme_repeat
            : ProgrammeRepeatEnum::from((string) $programme->programme_repeat);

        $programme->weekdays = $repeat->isWeekly()
            ? array_values(array_unique(array_map('intval', (array) $programme->weekdays)))
            : null;

        if (! $repeat->isMonthly()) {
            $programme->month_week = null;
            $programme->month_weekday = null;
        }

        if (! $programme->start_time) {
            $programme->end_time = null;
        }
    }

    /**
     * Everything published, section by section in the enum's order, for the
     * public page. Empty sections are left out.
     *
     * @return Collection<string, Collection<int, ParishProgramme>>
     */
    public function bySection(?Outstation $outstation = null): Collection
    {
        $programmes = ParishProgramme::query()->active()
            ->with('outstation:id,name,slug,status')
            ->when($outstation, fn ($query) => $query->where('outstation_id', $outstation->id))
            ->inFlowOrder()->get()
            // A hidden outstation's programmes are not advertised.
            ->filter(fn (ParishProgramme $programme) => ! $programme->outstation || $programme->outstation->status->isActive());

        return collect(ProgrammeGroupEnum::cases())
            ->mapWithKeys(fn (ProgrammeGroupEnum $group) => [$group->value => $programmes->where('programme_group', $group)->values()])
            ->filter(fn (Collection $rows) => $rows->isNotEmpty());
    }

    /**
     * What holds on one parish date, in time order. Given groups, only those.
     *
     * @param  array<int, ProgrammeGroupEnum>  $groups
     * @return Collection<int, ParishProgramme>
     */
    public function onDate(CarbonInterface $date, array $groups = []): Collection
    {
        return ParishProgramme::query()->active()
            ->with('outstation:id,name,status')
            ->when($groups !== [], fn ($query) => $query->whereIn('programme_group', $groups))
            ->inFlowOrder()->get()
            ->filter(fn (ParishProgramme $programme) => (! $programme->outstation || $programme->outstation->status->isActive()) && $programme->occursOn($date))
            ->values();
    }

    public function hasPublished(): bool
    {
        return ParishProgramme::query()->active()->exists();
    }
}
