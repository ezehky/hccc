<?php

use App\Enums\OfficeHourGroupEnum;
use App\Models\IntentionType;
use App\Services\AppointmentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The catechist office, as the public sees it: guidance, hours and how direct
 * payment works. The private queues - today's intentions, transfer slips - live
 * in the staff dashboard and nowhere here.
 */
new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('mass-liturgy', 'catechist-office');
    }

    #[Computed]
    public function hours(): Collection
    {
        return app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::CATECHIST_OFFICE);
    }

    #[Computed]
    public function types(): Collection
    {
        return IntentionType::query()->active()->inFlowOrder()->get();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Offices')" :title="__('Catechist office')">
        {{ __('The catechist office receives Mass intentions and keeps the record of every Mass offered for them.') }}
        <x-slot:actions>
            <flux:button :href="route('mass.book')" variant="primary" icon="book-open" wire:navigate>{{ __('Book a Mass') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-8 lg:col-span-2">
            <section>
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Mass intentions') }}</h2>
                @if ($this->types->isEmpty())
                    <p class="mt-2 text-sm text-slate-500">{{ __('Intention types and offerings will be published by the parish.') }}</p>
                @else
                    <ul class="mt-3 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
                        @foreach ($this->types as $type)
                            <li class="px-5 py-3 text-sm">
                                <p class="font-medium text-ink dark:text-white">{{ $type->name }}</p>
                                @if ($type->guidance)<p class="text-slate-600 dark:text-slate-400">{{ $type->guidance }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="rounded-2xl bg-lime-50 p-6 dark:bg-lime-500/10">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Paying at the office') }}</h2>
                <p class="mt-2 text-sm text-slate-700 dark:text-slate-200">{{ __('Paid at the catechist office? Your booking is entered by the catechist. Sign in to see it once linked to your account.') }}</p>
            </section>

            @if (filled(data_get($_configs, 'parish.catechist_note')))
                <section>
                    <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Requirements') }}</h2>
                    <p class="mt-2 text-sm whitespace-pre-line text-slate-700 dark:text-slate-300">{{ data_get($_configs, 'parish.catechist_note') }}</p>
                </section>
            @endif
        </div>

        <aside class="space-y-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Office hours') }}</h2>
                <div class="mt-3"><x-parish.hours :hours="$this->hours" /></div>
            </div>
            @if (filled(data_get($_configs, 'parish.catechist_contact')))
                <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
                    <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Contact') }}</h2>
                    <p class="mt-2 whitespace-pre-line">{{ data_get($_configs, 'parish.catechist_contact') }}</p>
                </div>
            @endif
        </aside>
    </div>
</div>
