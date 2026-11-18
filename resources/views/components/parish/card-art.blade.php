{{--
    Line drawings behind the homepage cards: a church, an open book, wheat and a
    chalice. Decoration only, never a picture of the parish, so a card without a
    photo still has depth. Colour and size come from the class.

        <x-parish.card-art name="church" class="absolute -right-6 -bottom-4 w-56 text-white/10" />
--}}
@props(['name'])

<svg viewBox="0 0 200 200" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" {{ $attributes->class('pointer-events-none') }}>
    @switch($name)
        @case('church')
            <path d="M100 8v26M91 17h18" />
            <path d="M80 80 100 40l20 40" />
            <path d="M80 80v105h40V80" />
            <circle cx="100" cy="98" r="8" />
            <path d="M92 185v-22a8 8 0 0 1 16 0v22" />
            <path d="M120 185v-70l35-24 35 24v70" />
            <path d="M80 185v-55l-30-14-30 14v55" />
            <path d="M136 150v-14a5 5 0 0 1 10 0v14zM164 150v-14a5 5 0 0 1 10 0v14zM30 160v-12a5 5 0 0 1 10 0v12zM58 160v-12a5 5 0 0 1 10 0v12z" />
            <path d="M4 185h192" />
            @break

        @case('book')
            <path d="M100 62C80 50 46 47 18 54v100c28-7 62-4 82 8 20-12 54-15 82-8V54c-28-7-62-4-82 8Z" />
            <path d="M100 62v100" />
            <path d="M32 74c18-3 38-1 54 6M32 90c18-3 38-1 54 6M32 106c18-3 38-1 54 6M32 122c18-3 38-1 54 6" />
            <path d="M114 80c16-7 36-9 54-6M114 96c16-7 36-9 54-6M114 112c16-7 36-9 54-6M114 128c16-7 36-9 54-6" />
            <path d="M150 156v34l7-7 7 7v-36" />
            <path d="M100 40v-22M91 27h18" />
            @break

        @case('wheat')
            @foreach ([-14, 0, 14] as $tilt)
                <g transform="rotate({{ $tilt }} 100 196)">
                    <path d="M100 196V34" />
                    @foreach (range(0, 6) as $i)
                        <ellipse cx="92" cy="{{ 46 + $i * 15 }}" rx="5" ry="10" transform="rotate(-28 92 {{ 46 + $i * 15 }})" />
                        <ellipse cx="108" cy="{{ 46 + $i * 15 }}" rx="5" ry="10" transform="rotate(28 108 {{ 46 + $i * 15 }})" />
                    @endforeach
                    <path d="M100 34v-14" />
                </g>
            @endforeach
            @break

        @case('chalice')
            <circle cx="100" cy="30" r="17" />
            <path d="M100 19v22M89 30h22" />
            <path d="M58 60h84c0 40-18 60-42 62-24-2-42-22-42-62Z" />
            <path d="M100 122v36" />
            <ellipse cx="100" cy="138" rx="9" ry="5" />
            <path d="M66 184c8-16 60-16 68 0Z" />
            <path d="M58 60c0 6 2 12 4 17M142 60c0 6-2 12-4 17" />
            @break
    @endswitch
</svg>
