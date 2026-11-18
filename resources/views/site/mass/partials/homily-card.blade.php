{{-- One homily as a card: the recording's thumbnail when there is one. --}}
<x-parish.card
    :href="route('mass.homily', $mass)"
    :image="$mass->homilyImage()"
    :title="$mass->homily_title"
    :eyebrow="$mass->mass_date->format('j M Y').($mass->homilist ? ' · '.$mass->homilist->displayName() : '')"
    placeholder="microphone"
>
    @if ($mass->video)
        <x-slot:badge><flux:badge size="sm" color="red" icon="play">{{ __('Video') }}</flux:badge></x-slot:badge>
    @endif
    {{ str($mass->homily_summary)->limit(120) }}
</x-parish.card>
