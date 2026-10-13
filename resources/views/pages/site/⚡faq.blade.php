<?php

use App\Models\Faq;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('faq');
    }

    #[Computed]
    public function faqs(): Collection
    {
        return Faq::query()->active()->inFlowOrder()->get();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Help')" :title="__('Questions & answers')">
        <x-slot:actions>
            <flux:button :href="route('search')" icon="magnifying-glass" wire:navigate>{{ __('Search the site') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    @if ($this->faqs->isEmpty())
        <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
            <x-parish.empty icon="question-mark-circle" :title="__('No questions have been published yet')">
                {{ __('Try') }} <a href="{{ route('mass.times') }}" wire:navigate class="underline">{{ __('Mass times') }}</a>, <a href="{{ route('parish-office') }}" wire:navigate class="underline">{{ __('the parish office') }}</a> {{ __('or') }} <a href="{{ route('contact') }}" wire:navigate class="underline">{{ __('contact us') }}</a>.
            </x-parish.empty>
        </div>
    @else
        <x-site.faq :faqs="$this->faqs" />
    @endif
</div>
