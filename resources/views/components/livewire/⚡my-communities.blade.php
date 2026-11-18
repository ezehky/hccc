<?php

use App\Services\HarvestService;
use App\Services\SocietyService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Where the signed-in account belongs: their zone and their societies, each
 * with the executive to call, and the current harvest committee.
 *
 *     <livewire:livewire.my-communities />
 *
 * On both dashboards, because an administrator is a parishioner too. Read-only
 * and always about the signed-in account - nothing here takes an id.
 */
new class extends Component
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function communities(): Collection
    {
        return app(SocietyService::class)->communitiesFor(auth()->user());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function harvestCommittee(): array
    {
        return app(HarvestService::class)->committeeContacts();
    }

    #[Computed]
    public function harvestYear(): ?int
    {
        return app(HarvestService::class)->current()?->year;
    }

    #[Computed]
    public function hasZone(): bool
    {
        return $this->communities->contains(fn (array $community) => $community['society']->isZone());
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="lg" class="font-heading font-bold">{{ __('My zone & societies') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Where you belong, and the executive to contact in each.') }}</flux:text>
            </div>
            <flux:button size="sm" variant="ghost" :href="route('societies')" icon-trailing="arrow-up-right" target="_blank">{{ __('All societies') }}</flux:button>
        </div>

        @unless ($this->hasZone)
            <flux:callout icon="map-pin" variant="secondary">
                <flux:callout.text>{{ __('You are not in a zone yet. Ask the parish office or your zone executive to add you.') }}</flux:callout.text>
            </flux:callout>
        @endunless

        @forelse ($this->communities as $community)
            <div class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-white/10" wire:key="community-{{ $community['society']->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-heading font-semibold">{{ $community['society']->name }}</p>
                            <flux:badge size="sm" :color="match ($community['society']->kind()) { 'zone' => 'sky', 'outstation' => 'teal', default => 'slate' }">{{ match ($community['society']->kind()) { 'zone' => __('Zone'), 'outstation' => __('Outstation'), default => __('Society') } }}</flux:badge>
                            @if ($community['office'])
                                <flux:badge size="sm" color="lime">{{ $community['office'] }}</flux:badge>
                            @endif
                        </div>
                        @if ($community['society']->meeting_schedule)
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $community['society']->meeting_schedule }}</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($community['officer'])
                            <flux:button size="sm" variant="primary" icon="user-group" :href="route('user.society', ['society' => $community['society']->id])" wire:navigate>{{ __('Manage') }}</flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" :href="$community['url']" target="_blank">{{ __('Public page') }}</flux:button>
                    </div>
                </div>

                @if ($community['executive'])
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($community['executive'] as $contact)
                            <x-parish.contact-card :$contact />
                        @endforeach
                    </div>
                @else
                    <flux:text size="sm">{{ __('No executive is serving at the moment.') }}</flux:text>
                @endif
            </div>
        @empty
            <flux:text>{{ __('You are not on the roll of any society yet. A society\'s president or secretary can add you.') }}</flux:text>
        @endforelse
    </flux:card>

    @if ($this->harvestCommittee)
        <flux:card class="space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <flux:heading size="lg" class="font-heading font-bold">{{ __('Harvest :year committee', ['year' => $this->harvestYear]) }}</flux:heading>
                    <flux:text class="mt-1">{{ __('For levies, pledges and anything about this year\'s harvest.') }}</flux:text>
                </div>
                <flux:button size="sm" variant="ghost" :href="route('harvest')" icon-trailing="arrow-up-right" target="_blank">{{ __('Harvest page') }}</flux:button>
            </div>
            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->harvestCommittee as $contact)
                    <x-parish.contact-card :$contact />
                @endforeach
            </div>
        </flux:card>
    @endif
</div>
