<?php

use App\Enums\SocietyGroupEnum;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The society directory. Approved descriptions and public contact routes only -
 * never a membership list or an officer's private phone number.
 */
new #[Layout('layouts::site')] class extends Component
{
    #[Url]
    public string $search = '';

    #[Url]
    public string $group = '';

    public function mount(): void
    {
        kSetSiteTitle('societies');
    }

    #[Computed]
    public function societies(): Collection
    {
        return app(ParishContentService::class)->societies()
            ->when($this->group, fn ($list) => $list->filter(fn ($society) => $society->society_group->value === $this->group))
            ->when($this->search, fn ($list) => $list->filter(fn ($society) => str_contains(mb_strtolower($society->name.' '.$society->summary), mb_strtolower($this->search))))
            ->values();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Societies')" :title="__('Societies & apostolates')">
        {{ __('Groups that pray, serve and grow together at Holy Cross. To join, contact a society through the details on its page or ask at the parish office.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <div class="mb-8 grid gap-4 sm:grid-cols-2 lg:max-w-2xl">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search societies')" :aria-label="__('Search societies')" />
            <flux:select wire:model.live="group" :aria-label="__('Category')">
                <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                @foreach (SocietyGroupEnum::cases() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        @if ($this->societies->isEmpty())
            <x-parish.empty icon="user-group" :title="$search || $group ? __('No society matches') : __('The society directory is being prepared')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->societies as $society)
                    <x-parish.card wire:key="society-{{ $society->id }}" :href="route('societies.show', $society)" :image="$society->image ? $society->imageUrl() : null" :title="$society->name" :eyebrow="$society->society_group->label()">
                        {{ $society->summary }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
