<?php

use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Marriage banns. Only approved banns inside their publication window, and only
 * the fields the table holds - names and parishes, never an address, a phone
 * number or an identity document.
 */
new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('sacraments', 'marriage-banns');
    }

    #[Computed]
    public function banns(): Collection
    {
        return app(ParishContentService::class)->banns();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Sacraments')" :title="__('Marriage banns')" :crumbs="[__('Sacraments') => route('sacraments')]">
        {{ __('The following intend to marry. Anyone who knows of an impediment is asked to inform the parish priest in confidence.') }}
        <x-slot:actions>
            <flux:button :href="route('parish-office')" variant="primary" wire:navigate>{{ __('Contact parish office') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6">
        @if ($this->banns->isEmpty())
            <x-parish.empty icon="heart" :title="__('No banns are being published at present')" />
        @else
            <ul class="space-y-4">
                @foreach ($this->banns as $bann)
                    <li id="{{ $bann->slug }}" class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                        <p class="font-heading text-xl font-bold text-ink dark:text-white">{{ $bann->groom_name }} <span class="text-lime-700">&amp;</span> {{ $bann->bride_name }}</p>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            {{ collect([$bann->groom_parish, $bann->bride_parish])->filter()->implode(' · ') }}
                        </p>
                        <p class="mt-2 text-xs text-slate-500">{{ __('Published from :from to :until · :rounds rounds', ['from' => $bann->publish_from->format('j M'), 'until' => $bann->publish_until->format('j M Y'), 'rounds' => $bann->rounds]) }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
