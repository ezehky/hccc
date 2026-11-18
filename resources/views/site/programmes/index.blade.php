<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Parish programmes')" :crumbs="[__('Parish') => route('about')]">
        {{ __('Confession, adoration, classes and gatherings through the week and the month.') }}
        <x-slot:actions>
            <flux:button :href="route('mass.times')" variant="primary" icon="clock">{{ __('Mass times') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-5xl px-4 pb-12 sm:px-6">
        @if ($sections->isEmpty())
            <x-parish.empty icon="calendar-days" :title="__('The parish programme is being prepared')" />
        @else
            {{-- Section links, for a long page. --}}
            <nav aria-label="{{ __('Sections') }}" class="mb-6 flex flex-wrap gap-2">
                @foreach ($sections as $group => $programmes)
                    <a href="#{{ $group }}" class="rounded-full border border-slate-200 bg-white px-4 py-1.5 text-sm font-medium text-navy-900 transition-colors hover:border-brand-400">{{ __(\App\Enums\ProgrammeGroupEnum::from($group)->label()) }}</a>
                @endforeach
            </nav>

            <div class="space-y-6">
                @foreach ($sections as $group => $programmes)
                    @php($case = \App\Enums\ProgrammeGroupEnum::from($group))
                    <section id="{{ $group }}" class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-6">
                        <h2 class="flex items-center gap-2 font-heading text-xl font-bold text-ink">
                            <flux:icon :icon="$case->icon()" class="size-5 text-brand-600" /> {{ __($case->label()) }}
                        </h2>
                        <div class="mt-2">
                            @include('site.programmes.partials.list', ['programmes' => $programmes])
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    </div>
</div>
</x-layouts.site>
