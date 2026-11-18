<x-layouts.site>
<div>
    <x-parish.page-intro
        :eyebrow="$society->isZone() ? ($society->zone?->display_name ? $society->zone->name : __('Zone')) : $society->society_group->label().($society->outstation ? ' · '.$society->outstation->name : '')"
        :title="$society->name"
        :crumbs="$society->isZone() ? [__('Zones') => route('zones')] : [__('Societies') => route('societies')]"
    >
        {{ $society->summary }}
        @php($isOfficer = auth()->check() && app(\App\Services\SocietyService::class)->isOfficer(auth()->user(), $society))
        @if ($society->public_contact || $isOfficer)
            <x-slot:actions>
                @if ($isOfficer)
                    <flux:button :href="route('user.society', ['society' => $society->id])" icon="user-group">{{ $society->isZone() ? __('Manage zone') : __('Manage society') }}</flux:button>
                @endif
                @if ($society->public_contact)
                    <flux:button :href="route('contact')" variant="primary" icon="envelope">{{ $society->isZone() ? __('Contact zone') : __('Contact society') }}</flux:button>
                @endif
            </x-slot:actions>
        @endif
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-10 lg:col-span-2">
            @if ($society->description)
                {{-- Sanitised on save by SocietyService::descriptionHtml(). --}}
                <div class="rich-prose text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">{!! $society->description !!}</div>
            @endif

            <section>
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Announcements') }}</h2>
                @forelse ($notices as $notice)
                    <a href="{{ route('notices.show', $notice->slug) }}" class="mt-3 block rounded-xl border border-slate-200 bg-white px-4 py-3 hover:border-brand-400 dark:border-white/10 dark:bg-slate-900">
                        <span class="font-medium text-ink dark:text-white">{{ $notice->title }}</span>
                    </a>
                @empty
                    <p class="mt-2 text-sm text-slate-500">{{ __('No announcements right now.') }}</p>
                @endforelse
            </section>

            @if ($events->isNotEmpty())
                <section>
                    <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Upcoming activities') }}</h2>
                    @foreach ($events as $event)
                        <a href="{{ route('events.show', $event) }}" class="mt-3 flex justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm dark:border-white/10 dark:bg-slate-900">
                            <span class="font-medium text-ink dark:text-white">{{ $event->title }}</span>
                            <span class="text-slate-500">{{ $event->starts_on->format('j M') }}</span>
                        </a>
                    @endforeach
                </section>
            @endif
        </div>

        <aside class="space-y-5">
            @if ($society->meeting_schedule)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading font-bold text-ink dark:text-white">{{ __('Meetings') }}</p>
                    <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $society->meeting_schedule }}</p>
                </div>
            @endif
            @if ($executives->isNotEmpty())
                <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading font-bold text-ink dark:text-white">{{ __('Executives') }}</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($executives as $officer)
                            <li class="flex justify-between gap-3"><span>{{ $officer->user?->name }}</span><span class="text-slate-500">{{ $officer->officer_role->label() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($society->public_contact)
                <div class="rounded-2xl bg-brand-50 p-5 text-sm dark:bg-brand-500/10">
                    <p class="font-heading font-bold text-ink dark:text-white">{{ __('How to join') }}</p>
                    <p class="mt-1 whitespace-pre-line text-slate-700 dark:text-slate-200">{{ $society->public_contact }}</p>
                </div>
            @endif
        </aside>
    </div>
</div>
</x-layouts.site>
