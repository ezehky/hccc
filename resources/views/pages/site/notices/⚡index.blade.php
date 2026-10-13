<?php

use App\Models\Society;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::site')] class extends Component
{
    use WithPagination;

    #[Url]
    public ?string $society = null;

    public function mount(): void
    {
        kSetSiteTitle('parish-life', 'announcements');
    }

    #[Computed]
    public function notices()
    {
        $societyId = $this->society ? Society::query()->active()->where('slug', $this->society)->value('id') : null;

        return app(ParishContentService::class)->notices($societyId)->paginate(12);
    }

    #[Computed]
    public function societies(): Collection
    {
        return Society::query()->active()->whereHas('notices', fn ($query) => $query->published())->orderBy('name')->get();
    }

    public function updatedSociety(): void
    {
        $this->resetPage();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Announcements')" :crumbs="[__('Parish Life') => route('parish-life')]">
        {{ __('Parish notices and approved announcements from our societies.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($this->societies->isNotEmpty())
            <div class="mb-6 max-w-xs">
                <flux:select wire:model.live="society" :label="__('From')">
                    <flux:select.option value="">{{ __('Everyone') }}</flux:select.option>
                    @foreach ($this->societies as $item)
                        <flux:select.option :value="$item->slug">{{ $item->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif

        @if ($this->notices->isEmpty())
            <x-parish.empty icon="megaphone" :title="__('No announcements right now')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->notices as $notice)
                    <x-parish.card wire:key="notice-{{ $notice->id }}" :href="route('notices.show', $notice->slug)" :image="$notice->image ? $notice->imageUrl() : null" :title="$notice->title" :eyebrow="($notice->is_pinned ? __('Pinned').' · ' : '').($notice->society?->name ?? __('Parish'))">
                        {{ $notice->excerpt ?: str($notice->body)->stripTags()->limit(160) }}
                    </x-parish.card>
                @endforeach
            </div>
            <div class="mt-8">{{ $this->notices->links() }}</div>
        @endif
    </div>
</div>
