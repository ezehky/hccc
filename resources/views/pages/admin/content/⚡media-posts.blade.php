<?php

use App\Models\MediaPost;
use App\Services\ImageLibraryService;
use App\Services\ParishContentService;
use App\Services\VideoLibraryService;
use App\Traits\WithRecordEditor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The media team's write-ups - one row per occasion, newest first - behind the
 * public Activities page. The form is long (a description and two libraries of
 * picks), so it lives on its own page.
 */
new class extends Component
{
    use WithPagination, WithRecordEditor;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $subject = '';

    public function mount(): void
    {
        kSetSiteTitle('content', 'media-posts');
        $this->setPageGate('content.media-posts');

        $this->search = mb_substr($this->search, 0, 100);
    }

    #[Computed]
    public function posts(): LengthAwarePaginator
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';

        return MediaPost::query()
            ->withCount(['photoUsages', 'videoUsages'])
            ->when(filled($this->subject), fn ($query) => $query->where('subject', $this->subject))
            ->when(mb_strlen(trim($this->search)) >= 2, fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', $like)
                ->orWhere('subject', 'like', $like)))
            ->newestFirst()
            ->paginate(20);
    }

    #[Computed]
    public function subjects(): Collection
    {
        return app(ParishContentService::class)->mediaSubjects(publishedOnly: false);
    }

    public function updated(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
        $this->resetPage();
    }

    protected function editorModel(): string
    {
        return MediaPost::class;
    }

    protected function editorSubject(): string
    {
        return 'media post';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.media-posts', 'create' => 'admin.media-posts.create', 'edit' => 'admin.media-posts.edit'];
    }

    /**
     * A deleted post lets go of its photos and videos, so the libraries stop
     * guarding files nothing shows any more.
     */
    protected function editorBeforeDelete(Model $record): void
    {
        app(ImageLibraryService::class)->detach($record, 'photos');
        app(VideoLibraryService::class)->detach($record, 'videos');
    }

    protected function afterEditorChange(): void
    {
        unset($this->posts, $this->subjects);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="grid w-full gap-3 sm:grid-cols-2 lg:max-w-2xl">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" clearable :label="__('Search')" :placeholder="__('e.g. Throne Room')" />
            <flux:select wire:model.live="subject" :label="__('Subject')">
                <flux:select.option value="">{{ __('All subjects') }}</flux:select.option>
                @foreach ($this->subjects as $option)
                    <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex gap-2">
            <flux:button :href="route('activities')" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View public page') }}</flux:button>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add media post') }}</x-dashboard.gate.button>
        </div>
    </div>

    <flux:card>
        <flux:table :paginate="$this->posts">
            <flux:table.columns>
                <flux:table.column>{{ __('Date') }}</flux:table.column>
                <flux:table.column>{{ __('Post') }}</flux:table.column>
                <flux:table.column>{{ __('Subject') }}</flux:table.column>
                <flux:table.column>{{ __('Photos') }}</flux:table.column>
                <flux:table.column>{{ __('Videos') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->posts as $post)
                    <flux:table.row wire:key="media-post-{{ $post->id }}">
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ $post->held_on->format('D j M Y') }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                @if ($post->image)
                                    <img src="{{ $post->imageUrl() }}" alt="{{ $post->title }}" class="h-8 w-8 rounded object-cover">
                                @endif
                                <span class="font-medium">{{ $post->title }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $post->subject ?: '—' }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $post->photo_usages_count }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $post->video_usages_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$post->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $post->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $post->id }})">{{ $post->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $post->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7" class="text-center">{{ $search || $subject ? __('No media posts match the filter.') : __('No media posts yet. Add the first one after the next Mass or event.') }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this media post?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete" />
</div>
