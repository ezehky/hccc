<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Contact')" :title="__('Contact the parish')">
        {{ __('Directions, contacts and opening hours.') }}
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-6 px-4 py-12 sm:px-6 md:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
            <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Address') }}</h2>
            @if (filled($_configs['address'] ?? null))
                <address class="mt-2 whitespace-pre-line not-italic">{{ $_configs['address'] }}</address>
            @else
                <p class="mt-2 text-slate-500">{{ __('The parish address has not been published yet.') }}</p>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
            <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Parish office') }}</h2>
            @if (filled($_configs['phone'] ?? null))<p class="mt-2"><a href="tel:{{ $_configs['phone'] }}" class="font-medium text-brand-700 dark:text-brand-300">{{ $_configs['phone'] }}</a></p>@endif
            @if (filled($_configs['email'] ?? null))<p><a href="mailto:{{ $_configs['email'] }}" class="font-medium break-all text-brand-700 dark:text-brand-300">{{ $_configs['email'] }}</a></p>@endif
            <div class="mt-3"><x-parish.hours :hours="$officeHours" /></div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm dark:border-white/10 dark:bg-slate-900">
            <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Catechist office') }}</h2>
            @foreach ($catechists as $catechist)
                <p class="mt-2"><span class="font-medium">{{ $catechist->name }}</span>@if ($phone = $catechist->phoneInternational()) · <a href="tel:{{ $phone }}" class="font-medium text-brand-700 dark:text-brand-300">{{ $phone }}</a>@endif</p>
            @endforeach
            <div class="mt-3"><x-parish.hours :hours="$catechistHours" /></div>
        </div>
    </div>

    <x-site.contact :locations="$locations" />
</div>
</x-layouts.site>
