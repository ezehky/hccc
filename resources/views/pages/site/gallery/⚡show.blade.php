<?php

use App\Models\ImageFolder;
use App\Services\ParishContentService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::site')] class extends Component
{
    use WithPagination;

    public ImageFolder $album;

    public function mount(int $folder): void
    {
        // Only a public parish album; a member's folder or a private one is a 404.
        $this->album = app(ParishContentService::class)->albums()->whereKey($folder)->firstOrFail();

        kSetSiteTitle('news', $this->album->name);
    }

    #[Computed]
    public function photos()
    {
        return app(ParishContentService::class)->albumImages($this->album)->paginate(24);
    }
};
?>

<div x-data="{ open: null }" @keydown.escape.window="open = null">
    <x-parish.page-intro :eyebrow="__('Gallery')" :title="$album->name" :crumbs="[__('Gallery') => route('gallery')]" />

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($this->photos->isEmpty())
            <x-parish.empty icon="photo" :title="__('This album has no public photos yet')" />
        @else
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($this->photos as $photo)
                    <li wire:key="photo-{{ $photo->id }}">
                        <button type="button" class="block w-full overflow-hidden rounded-xl focus-visible:outline-2 focus-visible:outline-lime-600" @click="open = @js($photo->url())" aria-label="{{ __('Enlarge photo') }}{{ $photo->alt_text ? ': '.$photo->alt_text : '' }}">
                            <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?? '' }}" loading="lazy" class="aspect-square w-full object-cover">
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="mt-8">{{ $this->photos->links() }}</div>
        @endif
    </div>

    <div x-cloak x-show="open" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/90 p-4" role="dialog" aria-modal="true" @click="open = null">
        <img :src="open" alt="{{ __('Enlarged photo') }}" class="max-h-[90vh] max-w-full rounded-xl">
        <button type="button" class="absolute top-4 right-4 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" @click="open = null" aria-label="{{ __('Close') }}">
            <flux:icon.x-mark />
        </button>
    </div>
</div>
