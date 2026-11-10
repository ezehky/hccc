<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Find a parishioner')">
        {{ __('Parishioners who chose to be listed, with only what each of them chose to share. To be found here yourself, sign in and turn on Find Me on your profile.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <form method="GET" action="{{ route('find-me') }}" class="mb-8 flex gap-3 lg:max-w-2xl" role="search">
            <flux:input name="search" :value="$search" icon="magnifying-glass" :placeholder="__('e.g. Ngozi Okeke or HCC-000123')" :aria-label="__('Search by name or member number')" class="flex-1" />
            <flux:button type="submit" variant="primary">{{ __('Search') }}</flux:button>
        </form>

        @if ($results === null)
            <x-parish.empty icon="magnifying-glass" :title="__('Search for someone by name or member number')">
                {{ __('Type at least :count characters. Nobody is shown until you search.', ['count' => $minSearch]) }}
            </x-parish.empty>
        @elseif ($entries->isEmpty())
            <x-parish.empty icon="user" :title="__('Nobody listed matches that')">
                {{ __('They may not have turned on Find Me. The parish office can help you reach them.') }}
            </x-parish.empty>
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($entries as $entry)
                    <article class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex items-center gap-4">
                            @if ($entry['photo'])
                                <img src="{{ $entry['photo'] }}" alt="{{ $entry['name'] }}" class="size-16 shrink-0 rounded-full object-cover" loading="lazy">
                            @else
                                <span class="grid size-16 shrink-0 place-items-center rounded-full bg-navy-900 font-heading text-lg font-semibold text-white" aria-hidden="true">{{ $entry['initials'] }}</span>
                            @endif
                            <div class="min-w-0">
                                <h2 class="font-heading text-lg font-semibold text-navy-900">{{ trim(($entry['title'] ? $entry['title'].' ' : '').$entry['name']) }}</h2>
                                @if ($entry['zone'])
                                    <p class="text-sm text-slate-500">{{ $entry['zone'] }}</p>
                                @endif
                            </div>
                        </div>

                        @if ($entry['positions'])
                            <div>
                                <h3 class="text-xs font-medium tracking-wide text-slate-500 uppercase">{{ __('Posts') }}</h3>
                                <ul class="mt-1 space-y-0.5 text-sm text-navy-900">
                                    @foreach ($entry['positions'] as $position)
                                        <li>{{ $position }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($entry['societies'])
                            <div>
                                <h3 class="text-xs font-medium tracking-wide text-slate-500 uppercase">{{ __('Societies') }}</h3>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($entry['societies'] as $society)
                                        <span class="rounded-full bg-lime-50 px-2.5 py-0.5 text-xs font-medium text-lime-800">{{ $society }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if ($entry['phone'] || $entry['email'])
                            <div class="mt-auto space-y-1 border-t border-slate-100 pt-3 text-sm">
                                @if ($entry['phone'])
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $entry['phone']) }}" class="flex items-center gap-2 text-navy-900 hover:text-lime-700"><flux:icon.phone variant="micro" class="text-slate-400" /> {{ $entry['phone'] }}</a>
                                @endif
                                @if ($entry['email'])
                                    <a href="mailto:{{ $entry['email'] }}" class="flex items-center gap-2 break-all text-navy-900 hover:text-lime-700"><flux:icon.envelope variant="micro" class="text-slate-400" /> {{ $entry['email'] }}</a>
                                @endif
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            <div class="mt-8">{{ $results->links() }}</div>
        @endif
    </div>
</div>
</x-layouts.site>
