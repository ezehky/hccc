<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('News & Media')" :title="__('Gallery')" />

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($albums->isEmpty())
            <x-parish.empty icon="photo" :title="__('No albums have been published yet')" />
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($albums as $album)
                    <x-parish.card :href="route('gallery.show', $album)" :title="$album->name" :eyebrow="trans_choice(':count photo|:count photos', $album->images_count)" />
                @endforeach
            </div>
            <div class="mt-8">{{ $albums->links() }}</div>
        @endif
    </div>
</div>
</x-layouts.site>
