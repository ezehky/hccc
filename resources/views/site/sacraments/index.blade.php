<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Sacraments')" :title="__('The sacraments')">
        {{ __('The seven sacraments are encounters with Christ at every stage of life. Each page sets out what the parish office asks for and how to begin.') }}
        <x-slot:actions>
            <flux:button :href="route('parish-office')" variant="primary" icon="building-office-2">{{ __('Contact the parish office') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-7xl gap-5 px-4 py-12 sm:grid-cols-2 sm:px-6 lg:grid-cols-3">
        @foreach (\App\Enums\SacramentEnum::cases() as $sacrament)
            @php($page = $pages[$sacrament->value] ?? null)
            <article class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ $sacrament->label() }}</h2>
                <p class="mt-2 flex-1 text-sm text-slate-600 dark:text-slate-400">
                    {{ $page?->status->isActive() && $page->summary ? $page->summary : ($sacrament->isHolyOrders() ? __('Information and referral for those discerning a vocation.') : __('Requirements will be published by the parish office.')) }}
                </p>
                @if ($page?->status->isActive())
                    <a href="{{ route('sacraments.show', $sacrament->value) }}" class="mt-4 text-sm font-medium text-brand-700 hover:text-brand-800 dark:text-brand-300">{{ __('View requirements') }} &rarr;</a>
                @else
                    <span class="mt-4 text-sm text-slate-400">{{ __('Ask at the parish office') }}</span>
                @endif
            </article>
        @endforeach
    </div>
</div>
</x-layouts.site>
