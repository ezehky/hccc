<?php

use App\Models\MassOccurrence;
use App\Services\OutstationService;
use App\Traits\WithGateProps;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Each Mass's homily, livestream link and recording. A Mass is chosen from
 * the schedule - recent and upcoming dates - and its homily written on its
 * own page. These, not blog posts, fill the public "Homilies & reflections"
 * section and the homepage's Watch Homily button.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    /** "recent" (the last 60 days and the next week), "homilies" (with one), or "all". */
    #[Url]
    public string $show = 'recent';

    /** "parish", an outstation's id, or "" for every church. */
    #[Url]
    public string $church = '';

    #[Url]
    public string $date = '';

    public function mount(): void
    {
        kSetSiteTitle('mass', 'homilies');
        $this->setPageGate('mass.homilies');

        // Opens on today's Masses - the homily is usually added the same day.
        // Clearing the date shows the whole recent list.
        if ($this->date === '' && ! request()->has('date')) {
            $this->date = kParishNow()->toDateString();
        }
    }

    #[Computed]
    public function masses()
    {
        $today = kParishNow();

        return MassOccurrence::query()
            ->with('homilist.user:id,name,vocation', 'video:id,title')
            ->when($this->show === 'recent', fn (Builder $query) => $query
                ->whereDate('mass_date', '>=', $today->subDays(60)->toDateString())
                ->whereDate('mass_date', '<=', $today->addDays(7)->toDateString()))
            ->when($this->show === 'homilies', fn (Builder $query) => $query->whereNotNull('homily_title'))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date), fn (Builder $query) => $query->whereDate('mass_date', $this->date))
            ->when($this->church === 'parish', fn (Builder $query) => $query->whereNull('outstation_id'))
            ->when(ctype_digit($this->church), fn (Builder $query) => $query->where('outstation_id', (int) $this->church))
            ->orderByDesc('mass_date')->orderByDesc('start_time')
            ->paginate(20);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function churchOptions(): array
    {
        return app(OutstationService::class)->churchOptions();
    }

    public function updated(string $property): void
    {
        if (\in_array($property, ['show', 'church', 'date'], true)) {
            $this->resetPage();
        }
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <flux:radio.group wire:model.live="show" variant="segmented" class="w-fit">
            <flux:radio value="recent" :label="__('Recent Masses')" />
            <flux:radio value="homilies" :label="__('With a homily')" />
            <flux:radio value="all" :label="__('All')" />
        </flux:radio.group>
        <div class="flex flex-col gap-3 sm:flex-row">
            <flux:input type="date" wire:model.live="date" class="sm:w-48" :aria-label="__('Date')" clearable />
            @if ($this->churchOptions)
                <flux:select wire:model.live="church" class="sm:w-52">
                    <flux:select.option value="">{{ __('Every church') }}</flux:select.option>
                    @foreach ($this->churchOptions as $id => $name)
                        <flux:select.option :value="(string) $id">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>
    </div>

    <flux:card>
        <flux:table :paginate="$this->masses">
            <flux:table.columns>
                <flux:table.column>{{ __('Mass') }}</flux:table.column>
                <flux:table.column>{{ __('Homily') }}</flux:table.column>
                <flux:table.column>{{ __('Media') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->masses as $mass)
                    <flux:table.row wire:key="mass-{{ $mass->id }}">
                        <flux:table.cell class="whitespace-nowrap">
                            <p class="font-medium">{{ $mass->mass_date->format('D j M Y') }}</p>
                            <p class="text-xs text-slate-500">{{ $mass->timeAndPlace() }}@if ($mass->title) · {{ $mass->title }}@endif</p>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($mass->homily_title)
                                <p class="font-medium">{{ $mass->homily_title }}</p>
                                @if ($mass->homilist)<p class="text-xs text-slate-500">{{ $mass->homilist->displayName() }}</p>@endif
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex gap-1">
                                @if ($mass->video)<flux:badge size="sm" color="red" icon="play">{{ __('Video') }}</flux:badge>@endif
                                @if ($mass->homily_image)<flux:badge size="sm" color="zinc" icon="photo">{{ __('Cover') }}</flux:badge>@endif
                                @if ($mass->live_url)<flux:badge size="sm" color="sky" icon="signal">{{ __('Live link') }}</flux:badge>@endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($mass->homily_title)
                                <flux:badge size="sm" :color="$mass->homily_published ? 'green' : 'zinc'">{{ $mass->homily_published ? __('Published') : __('Draft') }}</flux:badge>
                                @if ($mass->homily_published && $mass->mass_date->isAfter(kParishNow()->endOfDay()))
                                    <span class="mt-1 block text-xs text-amber-700">{{ __('Shows from :date', ['date' => $mass->mass_date->format('j M')]) }}</span>
                                @endif
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" icon="pencil-square" :href="route('admin.mass.homilies.edit', $mass)" wire:navigate>{{ $mass->homily_title ? __('Edit') : __('Add homily') }}</x-dashboard.gate.button>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('No Masses match.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>
