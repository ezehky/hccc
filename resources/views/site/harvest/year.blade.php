<x-layouts.site>
<div>
    @if (! $harvest)
        <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Harvest & Bazaar')" />
        <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
            <x-parish.empty icon="sparkles" :title="__('This year\'s harvest has not been announced yet')">
                <a href="{{ route('harvest.archive') }}" class="font-medium text-lime-700 underline dark:text-lime-300">{{ __('See previous harvests') }}</a>
            </x-parish.empty>
        </div>
    @else
        <x-parish.page-intro :eyebrow="__('Harvest & Bazaar')" :title="__('Harvest :year', ['year' => $harvest->year])" :crumbs="[__('Parish Life') => route('parish-life')]">
            @if ($harvest->theme)<span class="font-heading text-lg italic">“{{ $harvest->theme }}”</span>@endif
            <span class="mt-2 block"><x-parish.status :enum="$harvest->harvest_stage" /></span>
            <x-slot:actions>
                @if ($harvest->acceptsPayments())
                    <flux:button :href="route('harvest.levy', $harvest->year)" variant="primary" icon="heart">{{ __('Pay levy / contribute') }}</flux:button>
                @endif
                <flux:button :href="route('harvest.archive')">{{ __('Previous years') }}</flux:button>
            </x-slot:actions>
        </x-parish.page-intro>

        <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
            <div class="space-y-10 lg:col-span-2">
                @if ($harvest->intro)
                    <div class="text-[15px] leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $harvest->intro }}</div>
                @endif

                @if ($next)
                    <div class="rounded-2xl bg-lime-50 p-6 dark:bg-lime-500/10">
                        <p class="text-xs font-semibold tracking-wider text-lime-800 uppercase dark:text-lime-300">{{ __('Next') }}</p>
                        <a href="{{ route('harvest.activity', [$harvest->year, $next->slug]) }}" class="mt-1 block font-heading text-xl font-bold text-ink hover:underline dark:text-white">{{ $next->title }}</a>
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ $next->activity_date?->format('l j F Y') }}@if ($next->start_time), {{ kParishTime($next->start_time) }}@endif</p>
                    </div>
                @endif

                <section>
                    <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ __('Programme') }}</h2>
                    @if ($programme->isEmpty())
                        <p class="mt-2 text-sm text-slate-500">{{ __('The programme will be published by the harvest committee.') }}</p>
                    @else
                        <ol class="mt-4 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
                            @foreach ($programme as $activity)
                                <li class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <p class="text-xs font-medium text-lime-700 dark:text-lime-300">{{ $activity->harvest_stage->label() }}</p>
                                        <a href="{{ route('harvest.activity', [$harvest->year, $activity->slug]) }}" class="font-medium text-ink hover:underline dark:text-white">{{ $activity->title }}</a>
                                        @if ($activity->society || $activity->zone)
                                            <p class="text-xs text-slate-500">{{ collect([$activity->society?->name, $activity->zone?->name])->filter()->implode(' · ') }}</p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                        <span>{{ $activity->activity_date?->format('D j M') ?? __('Date to be announced') }}</span>
                                        @unless ($activity->activity_status->isScheduled())
                                            <x-parish.status :enum="$activity->activity_status" />
                                        @endunless
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>

                @if ($photos->isNotEmpty())
                    <section>
                        <h2 class="font-heading text-2xl font-bold text-ink dark:text-white">{{ __('Gallery') }}</h2>
                        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach ($photos as $photo)
                                <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?? '' }}" loading="lazy" class="aspect-square rounded-xl object-cover">
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>

            <aside class="space-y-5">
                @if ($committee->isNotEmpty())
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                        <p class="font-heading font-bold text-ink dark:text-white">{{ __('Harvest committee') }}</p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($committee as $member)
                                <li class="flex justify-between gap-3"><span>{{ $member->user?->name }}</span><span class="text-right text-slate-500">{{ $member->committee_role->label() }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($harvest->levy_guidance)
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                        <p class="font-heading font-bold text-ink dark:text-white">{{ __('Levies & contributions') }}</p>
                        <p class="mt-1 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $harvest->levy_guidance }}</p>
                    </div>
                @endif

                @if ($progress !== null)
                    <div class="rounded-2xl bg-ink p-5 text-sm text-slate-200">
                        <p class="text-xs font-semibold tracking-wider text-lime-300 uppercase">{{ __('Verified so far') }}</p>
                        <p class="mt-1 font-heading text-2xl font-bold text-white">{!! kMoneyFormat($progress, convert: false) !!}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ __('Counts verified payments only.') }}</p>
                    </div>
                @endif
            </aside>
        </div>
    @endif
</div>
</x-layouts.site>
