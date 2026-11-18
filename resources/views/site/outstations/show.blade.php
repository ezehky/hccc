<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Outstation')" :title="$outstation->name" :crumbs="[__('Parish') => route('about'), __('Outstations') => route('outstations')]">
        {{ $outstation->address }}
        <x-slot:actions>
            <flux:button :href="route('parish-register', ['church' => $outstation->slug])" variant="primary" icon="user-plus">{{ __('Register here') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 pb-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-8 lg:col-span-2">
            @if ($outstation->image)
                <img src="{{ $outstation->imageUrl() }}" alt="{{ $outstation->name }}" class="aspect-video w-full rounded-2xl object-cover">
            @endif

            @if (filled($outstation->description))
                {{-- Sanitised on save, like every rich-text body. --}}
                <div class="rich-prose text-[15px] leading-relaxed text-slate-700">{!! $outstation->description !!}</div>
            @endif

            @if ($programmes->isNotEmpty())
                <section>
                    <h2 class="font-heading text-xl font-bold text-ink">{{ __('Programmes here') }}</h2>
                    <div class="mt-3 space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
                        @foreach ($programmes as $group => $rows)
                            <div>
                                <h3 class="text-sm font-semibold tracking-wider text-brand-700 uppercase">{{ __(\App\Enums\ProgrammeGroupEnum::from($group)->label()) }}</h3>
                                @include('site.programmes.partials.list', ['programmes' => $rows, 'showChurch' => false])
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($societies->isNotEmpty())
                <section>
                    <h2 class="font-heading text-xl font-bold text-ink">{{ __('Societies here') }}</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach ($societies as $society)
                            <x-parish.card :href="route('societies.show', $society)" :title="$society->name" :eyebrow="$society->society_group->label()">{{ $society->summary }}</x-parish.card>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($notices->isNotEmpty())
                <section>
                    <h2 class="font-heading text-xl font-bold text-ink">{{ __('Announcements') }}</h2>
                    @foreach ($notices as $notice)
                        <a href="{{ route('notices.show', $notice->slug) }}" class="mt-3 block rounded-xl border border-slate-200 bg-white px-4 py-3 hover:border-brand-400">
                            <span class="font-medium text-ink">{{ $notice->title }}</span>
                            @if ($notice->excerpt)
                                <span class="mt-1 block text-sm text-slate-600">{{ $notice->excerpt }}</span>
                            @endif
                        </a>
                    @endforeach
                </section>
            @endif

            @if ($outstation->mapUrl())
                <iframe src="{{ $outstation->mapUrl() }}" title="{{ __('Map to :name', ['name' => $outstation->name]) }}" class="aspect-video w-full rounded-2xl border border-slate-200" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            @endif
        </div>

        <aside class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-heading text-lg font-bold text-ink">{{ __('Mass times') }}</h2>
                <dl class="mt-3 divide-y divide-slate-100 text-sm">
                    @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="font-medium text-slate-700">{{ kWeekdayName($weekday) }}</dt>
                            <dd class="text-right text-slate-600 tabular-nums">{{ ($week[$weekday] ?? collect())->map(fn ($rule) => kParishTime($rule->start_time))->implode(' · ') ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
                <a href="{{ route('mass.times') }}" class="mt-4 inline-block text-sm font-medium text-brand-700">{{ __('Changes and other churches') }} &rarr;</a>
            </div>

            @if ($executive->isNotEmpty())
                <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm">
                    <h2 class="font-heading text-lg font-bold text-ink">{{ __('Who serves here') }}</h2>
                    <ul class="mt-3 space-y-2">
                        @foreach ($executive as $officer)
                            <li class="flex justify-between gap-3"><span class="text-slate-700">{{ $officer->user?->name }}</span><span class="text-slate-500">{{ $officer->officer_role->label() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($outstation->in_charge || $outstation->phone)
                <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm">
                    <h2 class="font-heading text-lg font-bold text-ink">{{ __('Contact') }}</h2>
                    @if ($outstation->in_charge)
                        <p class="mt-2 text-slate-700">{{ $outstation->in_charge }}</p>
                    @endif
                    @if ($outstation->phone)
                        <a href="tel:{{ preg_replace('/[^\d+]/', '', $outstation->phone) }}" class="mt-1 inline-block font-medium text-brand-700">{{ $outstation->phone }}</a>
                    @endif
                </div>
            @endif
        </aside>
    </div>
</div>
</x-layouts.site>
