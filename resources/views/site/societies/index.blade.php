<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Societies & apostolates')">
        {{ __('Groups that pray, serve and grow together at :parish. To join, contact a society through the details on its page or ask at the parish office.', ['parish' => data_get($_configs, 'name')]) }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <form method="GET" action="{{ route('societies') }}" class="mb-8 grid gap-4 sm:grid-cols-2 lg:max-w-2xl" role="search">
            <flux:input name="search" :value="$search" icon="magnifying-glass" :placeholder="__('e.g. Catholic Women Organisation')" :aria-label="__('Search societies')" />
            <flux:select name="group" :aria-label="__('Category')" onchange="this.form.requestSubmit()">
                <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                @foreach (\App\Enums\SocietyGroupEnum::selectable() as $case)
                    <flux:select.option :value="$case->value" :selected="$group === $case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </form>

        @if ($societies->isEmpty())
            <x-parish.empty icon="user-group" :title="$search || $group ? __('No society matches') : __('The society directory is being prepared')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($societies as $society)
                    <x-parish.card :href="route('societies.show', $society)" :image="$society->image ? $society->imageUrl() : null" :title="$society->name" :eyebrow="$society->society_group->label().($society->outstation ? ' · '.$society->outstation->name : '')">
                        {{ $society->summary }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
</x-layouts.site>
