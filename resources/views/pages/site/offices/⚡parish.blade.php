<?php

use App\Enums\OfficeHourGroupEnum;
use App\Models\OfficeService;
use App\Services\AppointmentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The parish office. Reception hours and each bookable service's own hours are
 * shown apart: the office being open says nothing about whether a priest is.
 */
new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('sacraments', 'parish-office');
    }

    #[Computed]
    public function hours(): Collection
    {
        return app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::PARISH_OFFICE);
    }

    #[Computed]
    public function services(): Collection
    {
        return OfficeService::query()->active()->inFlowOrder()->with('hours')->get();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Offices')" :title="__('Parish office')">
        {{ __('Baptism and marriage arrangements, letters, records and appointments with the priests.') }}
        <x-slot:actions>
            <flux:button :href="route('appointments.book')" variant="primary" icon="calendar-days" wire:navigate>{{ __('Book appointment') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-8 lg:col-span-2">
            <section>
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Appointments') }}</h2>
                @if ($this->services->isEmpty())
                    <p class="mt-2 text-sm text-slate-500">{{ __('Online appointment booking has not been opened yet. Please contact the office.') }}</p>
                @else
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        @foreach ($this->services as $service)
                            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-slate-900">
                                <p class="font-heading font-bold text-ink dark:text-white">{{ $service->name }}</p>
                                @if ($service->provider_name)<p class="text-sm text-slate-500">{{ $service->provider_name }}</p>@endif
                                @if ($service->description)<p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ $service->description }}</p>@endif
                                <div class="mt-3"><x-parish.hours :hours="$service->hours" :empty="__('Availability not published.')" /></div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            @if (filled(data_get($_configs, 'parish.office_services')))
                <section>
                    <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Services & requirements') }}</h2>
                    <p class="mt-2 text-sm whitespace-pre-line text-slate-700 dark:text-slate-300">{{ data_get($_configs, 'parish.office_services') }}</p>
                </section>
            @endif
        </div>

        <aside class="space-y-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Office hours') }}</h2>
                <div class="mt-3"><x-parish.hours :hours="$this->hours" /></div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Find us') }}</h2>
                <p class="mt-2 whitespace-pre-line">{{ data_get($_configs, 'parish.address') ?: __('The address has not been published yet.') }}</p>
                <a href="{{ route('contact') }}" wire:navigate class="mt-3 inline-block font-medium text-lime-700 dark:text-lime-300">{{ __('Contact details') }} &rarr;</a>
            </div>
        </aside>
    </div>
</div>
