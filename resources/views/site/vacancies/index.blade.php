<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Media')" :title="__('Vacancies')" />

    <div class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6">
        @if ($vacancies->isEmpty())
            <x-parish.empty icon="briefcase" :title="__('There are no open vacancies at the moment')" />
        @else
            <div class="space-y-4">
                @foreach ($vacancies as $vacancy)
                    <x-parish.card :href="route('vacancies.show', $vacancy)" :title="$vacancy->title" :eyebrow="$vacancy->closes_on ? __('Closes :date', ['date' => $vacancy->closes_on->format('j M Y')]) : __('Open until filled')">
                        {{ $vacancy->summary }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
</x-layouts.site>
