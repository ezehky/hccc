<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Sacraments')" :title="$page->sacrament->label()" :crumbs="[__('Sacraments') => route('sacraments')]">
        {{ $page->summary }}
        <x-slot:actions>
            @if (! $page->sacrament->isHolyOrders())
                <flux:button :href="route('appointments.book')" variant="primary" icon="calendar-days">{{ __('Request an appointment') }}</flux:button>
            @endif
            <flux:button :href="route('parish-office')">{{ __('Contact the office') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-3xl space-y-10 px-4 py-12 sm:px-6">
        <section>
            <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ __('Requirements') }}</h2>
            @if ($page->requirements)
                <div class="markdown-prose mt-4">{!! $requirements !!}</div>
            @else
                <p class="mt-2 text-sm text-slate-500">{{ __('The parish office will tell you what is needed.') }}</p>
            @endif
        </section>

        @if ($page->preparation)
            <section>
                <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ __('Preparation and timing') }}</h2>
                <div class="markdown-prose mt-4">{!! $preparation !!}</div>
            </section>
        @endif

        @if ($page->sacrament->isAnointing())
            <flux:callout icon="phone">
                @if (filled(data_get($_configs, 'parish.sick_call')))
                    <div class="rich-prose">{!! data_get($_configs, 'parish.sick_call') !!}</div>
                @else
                    {{ __('For a sick call, please contact the parish office during office hours.') }}
                @endif
            </flux:callout>
        @endif
    </div>
</div>
</x-layouts.site>
