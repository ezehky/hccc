<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Find a parishioner')">
        {{ __('Parishioners who chose to be listed, with only what each of them chose to share. To be found here yourself, sign in and turn on Find Me on your profile.') }}
        @auth
            <x-slot:actions>
                <flux:button :href="route('user.profile')" icon="user-circle">{{ __('My Find Me listing') }}</flux:button>
            </x-slot:actions>
        @endauth
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <form method="GET" action="{{ route('find-me') }}" class="mb-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-end" role="search">
            <flux:input name="search" :value="$search" icon="magnifying-glass" :label="__('Name or member number')" :placeholder="__('e.g. Ngozi Okeke or HCC-000123')" class="sm:col-span-2 lg:col-span-1" />
            @if ($societies->isNotEmpty())
                <flux:select name="society" :label="__('Society')">
                    <flux:select.option value="">{{ __('Any society') }}</flux:select.option>
                    @foreach ($societies as $item)
                        <flux:select.option :value="$item->id" :selected="$societyId === $item->id">{{ $item->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @if ($zones->isNotEmpty())
                <flux:select name="zone" :label="__('Zone')">
                    <flux:select.option value="">{{ __('Any zone') }}</flux:select.option>
                    @foreach ($zones as $item)
                        <flux:select.option :value="$item->id" :selected="$zoneId === $item->id">{{ $item->publicName() }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" class="flex-1 lg:flex-none">{{ __('Search') }}</flux:button>
                @if ($search !== '' || $societyId || $zoneId)
                    <flux:button :href="route('find-me')" variant="ghost">{{ __('Clear') }}</flux:button>
                @endif
            </div>
        </form>

        @if ($results === null)
            {{-- Nothing searched yet, or a term too short to be a search. A society
                 or zone on its own narrows a search rather than being one, unless
                 the parish lists everybody. --}}
            <x-parish.empty icon="magnifying-glass" :title="__('Search for someone by name or member number')">
                @if ($search !== '')
                    {{ __('Type at least :count characters.', ['count' => $minSearch]) }}
                @elseif ($societyId || $zoneId)
                    {{ __('Add a name or member number to search within that society or zone.') }}
                @else
                    {{ __('Type at least :count characters. Nobody is shown until you search.', ['count' => $minSearch]) }}
                @endif
            </x-parish.empty>
        @elseif ($entries->isEmpty())
            <x-parish.empty icon="user" :title="__('Nobody listed matches that')">
                {{ __('They may not have turned on Find Me, or may not show their society or zone. The parish office can help you reach them.') }}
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
                                        <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-800">{{ $society }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if ($entry['phone'] || $entry['email'])
                            <div class="mt-auto space-y-1 border-t border-slate-100 pt-3 text-sm">
                                @if ($entry['phone'])
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $entry['phone']) }}" class="flex items-center gap-2 text-navy-900 hover:text-brand-700"><flux:icon.phone variant="micro" class="text-slate-400" /> {{ $entry['phone'] }}</a>
                                @endif
                                @if ($entry['email'])
                                    <a href="mailto:{{ $entry['email'] }}" class="flex items-center gap-2 break-all text-navy-900 hover:text-brand-700"><flux:icon.envelope variant="micro" class="text-slate-400" /> {{ $entry['email'] }}</a>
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
