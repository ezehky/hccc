<?php

use App\Enums\ClergyGroupEnum;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Two routes, one screen: current clergy at /about/clergy, past priests and
 * local ordinaries at /about/leadership-history. The route default picks which,
 * so a past tenure never shares a list with somebody serving now.
 */
new #[Layout('layouts::site')] class extends Component
{
    public string $group = 'current';

    public function mount(string $group = 'current'): void
    {
        $this->group = $group === 'past' ? 'past' : 'current';

        kSetSiteTitle('about', $this->group === 'past' ? 'leadership-history' : 'clergy');
    }

    /**
     * @return array<string, Collection>
     */
    #[Computed]
    public function sections(): array
    {
        $service = app(ParishContentService::class);

        return $this->group === 'past'
            ? [
                ClergyGroupEnum::PAST->label() => $service->clergy(ClergyGroupEnum::PAST),
                ClergyGroupEnum::ORDINARY->label() => $service->clergy(ClergyGroupEnum::ORDINARY),
            ]
            : [ClergyGroupEnum::CURRENT->label() => $service->clergy(ClergyGroupEnum::CURRENT)];
    }
};
?>

<div>
    <x-parish.page-intro
        :eyebrow="__('About')"
        :title="$group === 'past' ? __('Past priests & local ordinaries') : __('Clergy & leadership')"
        :crumbs="[__('About') => route('about')]"
    >
        {{ $group === 'past' ? __('Those who have served the parish and the local Church, with their tenures.') : __('The priests serving Holy Cross today.') }}
        <x-slot:actions>
            @if ($group === 'past')
                <flux:button :href="route('about.clergy')">{{ __('Current clergy') }}</flux:button>
            @else
                <flux:button :href="route('about.leadership-history')">{{ __('Past priests & ordinaries') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="space-y-12 py-12">
        @foreach ($this->sections as $heading => $people)
            <x-parish.section :title="$heading">
                @if ($people->isEmpty())
                    <x-parish.empty icon="user" :title="__('Nothing has been published here yet')" />
                @else
                    <div class="grid gap-6 md:grid-cols-2">
                        @foreach ($people as $person)
                            <article class="flex gap-5 rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-slate-900" wire:key="clergy-{{ $person->id }}">
                                <img src="{{ $person->photoUrl() ?? $person->imageUrl() }}" alt="{{ $person->personName() }}" class="h-24 w-24 shrink-0 rounded-xl object-cover">
                                <div class="min-w-0">
                                    <h3 class="font-heading text-lg font-bold text-ink dark:text-white">{{ $person->displayName() }}</h3>
                                    @if ($person->position)
                                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ $person->position }}</p>
                                    @endif
                                    @if ($person->tenure())
                                        <p class="mt-1 text-xs font-medium text-lime-700 dark:text-lime-300">{{ $person->tenure() }}</p>
                                    @endif
                                    @if ($person->bio)
                                        <div class="rich-prose mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{!! $person->bio !!}</div>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </x-parish.section>
        @endforeach
    </div>
</div>
