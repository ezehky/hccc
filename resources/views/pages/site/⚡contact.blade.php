<?php

use App\Enums\OfficeHourGroupEnum;
use App\Services\AppointmentService;
use App\Services\SiteConfigurationService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Contact. Only details the parish has supplied are shown. There is no contact
 * form until a mail sender is configured and the parish decides who reads it -
 * a form that silently goes nowhere is worse than an email address.
 */
new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('contact');
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function locations(): array
    {
        return app(SiteConfigurationService::class)->contactLocations();
    }

    #[Computed]
    public function officeHours(): Collection
    {
        return app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::PARISH_OFFICE);
    }

    #[Computed]
    public function catechistHours(): Collection
    {
        return app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::CATECHIST_OFFICE);
    }
};
?>

@php($parish = (array) ($_configs['parish'] ?? []))

<div>
    <x-parish.page-intro :eyebrow="__('Contact')" :title="__('Contact the parish')">
        {{ __('Directions, contacts and opening hours.') }}
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-6 px-4 py-12 sm:px-6 md:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
            <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Address') }}</h2>
            @if (filled($parish['address'] ?? null))
                <address class="mt-2 whitespace-pre-line not-italic">{{ $parish['address'] }}</address>
                @if (filled($parish['directions'] ?? null))
                    <p class="mt-2 text-slate-600 dark:text-slate-400">{{ $parish['directions'] }}</p>
                @endif
            @else
                <p class="mt-2 text-slate-500">{{ __('The parish address has not been published yet.') }}</p>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
            <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Parish office') }}</h2>
            @if (filled($parish['phone'] ?? null))<p class="mt-2"><a href="tel:{{ $parish['phone'] }}" class="font-medium text-lime-700 dark:text-lime-300">{{ $parish['phone'] }}</a></p>@endif
            @if (filled($parish['email'] ?? null))<p><a href="mailto:{{ $parish['email'] }}" class="font-medium text-lime-700 dark:text-lime-300">{{ $parish['email'] }}</a></p>@endif
            <div class="mt-3"><x-parish.hours :hours="$this->officeHours" /></div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
            <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Catechist office') }}</h2>
            @if (filled($parish['catechist_contact'] ?? null))<p class="mt-2 whitespace-pre-line">{{ $parish['catechist_contact'] }}</p>@endif
            <div class="mt-3"><x-parish.hours :hours="$this->catechistHours" /></div>
        </div>
    </div>

    <x-site.contact :locations="$this->locations" />
</div>
