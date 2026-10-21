<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Help')" :title="__('Questions & answers')">
        <x-slot:actions>
            <flux:button :href="route('search')" icon="magnifying-glass">{{ __('Search the site') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    @if ($faqs->isEmpty())
        <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
            <x-parish.empty icon="question-mark-circle" :title="__('No questions have been published yet')">
                {{ __('Try') }} <a href="{{ route('mass.times') }}" class="underline">{{ __('Mass times') }}</a>, <a href="{{ route('parish-office') }}" class="underline">{{ __('the parish office') }}</a> {{ __('or') }} <a href="{{ route('contact') }}" class="underline">{{ __('contact us') }}</a>.
            </x-parish.empty>
        </div>
    @else
        <x-site.faq :faqs="$faqs" />
    @endif
</div>
</x-layouts.site>
