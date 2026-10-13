<?php

use App\Services\ParishContentService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Parish albums: the system folders in the image library an administrator has
 * made public. Transfer slips and other private documents are on a separate
 * private disk and can never be filed into one of these.
 */
new #[Layout('layouts::site')] class extends Component
{
    use WithPagination;

    public function mount(): void
    {
        kSetSiteTitle('news', 'gallery');
    }

    #[Computed]
    public function albums()
    {
        return app(ParishContentService::class)->albums()->withCount(['images' => fn ($query) => $query->where('visibility', 'public')])->paginate(12);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('News & Media')" :title="__('Gallery')" />

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($this->albums->isEmpty())
            <x-parish.empty icon="photo" :title="__('No albums have been published yet')" />
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->albums as $album)
                    <x-parish.card wire:key="album-{{ $album->id }}" :href="route('gallery.show', $album)" :title="$album->name" :eyebrow="trans_choice(':count photo|:count photos', $album->images_count)" />
                @endforeach
            </div>
            <div class="mt-8">{{ $this->albums->links() }}</div>
        @endif
    </div>
</div>
