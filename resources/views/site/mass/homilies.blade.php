<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="__('Homilies & reflections')" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ __('The homilies preached at Mass, with their recordings.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 pb-12 sm:px-6">
        @if ($homilies->isEmpty())
            <x-parish.empty icon="microphone" :title="__('No homilies have been published yet')" />
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($homilies as $mass)
                    @include('site.mass.partials.homily-card', ['mass' => $mass])
                @endforeach
            </div>
            <div class="mt-8">{{ $homilies->links() }}</div>
        @endif
    </div>
</div>
</x-layouts.site>
