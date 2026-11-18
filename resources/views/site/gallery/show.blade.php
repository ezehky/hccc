<x-layouts.site>
<div x-data="{ open: null }" @keydown.escape.window="open = null">
    <x-parish.page-intro :eyebrow="__('Photographs')" :title="$album->name" :crumbs="[__('Activities') => route('activities')]" />

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($photos->isEmpty())
            <x-parish.empty icon="photo" :title="__('This album has no public photos yet')" />
        @else
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($photos as $photo)
                    <li>
                        <button type="button" class="block w-full overflow-hidden rounded-xl focus-visible:outline-2 focus-visible:outline-brand-600" @click="open = @js($photo->url())" aria-label="{{ __('Enlarge photo') }}{{ $photo->alt_text ? ': '.$photo->alt_text : '' }}">
                            <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?? '' }}" loading="lazy" class="aspect-square w-full object-cover">
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="mt-8">{{ $photos->links() }}</div>
        @endif
    </div>

    <div x-cloak x-show="open" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/90 p-4" role="dialog" aria-modal="true" @click="open = null">
        <img :src="open" alt="{{ __('Enlarged photo') }}" class="max-h-[90vh] max-w-full rounded-xl">
        <button type="button" class="absolute top-4 right-4 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" @click="open = null" aria-label="{{ __('Close') }}">
            <flux:icon.x-mark />
        </button>
    </div>
</div>
</x-layouts.site>
