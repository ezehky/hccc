<?php

use App\Models\MediaPost;
use App\Services\BlogService;
use App\Services\ImageLibraryService;
use App\Services\ParishContentService;
use App\Services\VideoLibraryService;
use App\Traits\WithImagePicker;
use App\Traits\WithRecordEditor;
use App\Traits\WithVideoPicker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Write up one occasion for the Activities page - a Sunday Mass, a Throne Room
 * night, a retreat - and pick its photos and YouTube videos from the libraries.
 *
 * The photos and videos are slots, not columns: they are kept as usage rows,
 * written after the post itself is saved, which is also what stops the
 * libraries deleting anything a post still shows. Picking a photo into a
 * published post is what puts it on the public site, whatever its library
 * visibility says - the media team decides once, here.
 */
new class extends Component
{
    use WithImagePicker, WithRecordEditor, WithVideoPicker {
        WithRecordEditor::rules as editorFormRules;
    }

    public ?MediaPost $mediaPost = null;

    public function mount(): void
    {
        $this->loadEditor('content.media-posts', $this->mediaPost);

        if ($this->mediaPost) {
            $this->loadImageSlots($this->mediaPost);
            $this->loadVideoSlots($this->mediaPost);
        }

        kSetSiteTitle('content', 'media-posts', $this->mediaPost ? 'edit' : 'new');
    }

    protected function imageSlots(): array
    {
        return ['photos' => ['multiple' => true]];
    }

    protected function videoSlots(): array
    {
        return ['videos' => ['multiple' => true]];
    }

    /**
     * Subjects already in use, offered as suggestions so "Throne Room Worship"
     * is spelt the same way every week and the public filter stays tidy.
     */
    #[Computed]
    public function subjects(): Collection
    {
        return app(ParishContentService::class)->mediaSubjects(publishedOnly: false);
    }

    protected function rules(): array
    {
        return [
            ...$this->editorFormRules(),
            ...$this->imagePickerRules(),
            ...$this->videoPickerRules(),
        ];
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

    protected function editorDefaults(): array
    {
        return [
            'title' => '', 'subject' => '', 'held_on' => kParishNow()->toDateString(), 'live_url' => '',
            'image' => null, 'description' => '', 'status' => false,
        ];
    }

    /**
     * held_on may be in the past - the photos always come after the event.
     */
    protected function editorRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'subject' => ['nullable', 'string', 'max:120'],
            'held_on' => ['required', 'date'],
            'live_url' => ['nullable', 'url', 'starts_with:https://', 'max:255'],
            'image' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:50000'],
            'status' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        // The slug is set once, so a corrected title never breaks a shared link.
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);
        $record->subject = filled($record->subject) ? trim((string) $record->subject) : null;
        $record->user_id ??= auth()->id();

        $record->description = filled($record->description)
            ? app(BlogService::class)->sanitize((string) $record->description)
            : null;

        // Changing only the photos or videos leaves every column clean, and the
        // editor would then answer "no changes" without saving them. Touching
        // updated_at makes it a change, which is what it is.
        if (! $creating && $this->slotsChanged($record)) {
            $record->updated_at = now();
        }
    }

    protected function editorAfterSave(Model $record, bool $creating): void
    {
        $this->syncImageSlots($record);
        $this->syncVideoSlots($record);
    }

    protected function slotsChanged(Model $record): bool
    {
        return $this->imageIds('photos') !== app(ImageLibraryService::class)->usedImageIds($record, 'photos')
            || $this->videoIds('videos') !== app(VideoLibraryService::class)->usedVideoIds($record, 'videos');
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ $mediaPost ? __('Edit media post') : __('Add media post') }}</flux:heading>
        <div class="flex gap-2">
            @if ($mediaPost?->status->isActive())
                <flux:button :href="route('activities.show', $mediaPost)" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View') }}</flux:button>
            @endif
            <flux:button :href="route('admin.media-posts')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to media posts') }}</flux:button>
        </div>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Sunday Mass - 9 November')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:input wire:model="form.subject" list="media-subjects" :label="__('Subject')" :placeholder="__('e.g. Throne Room Worship')" :description="__('Type a new one or pick one used before.')" />
                    <datalist id="media-subjects">
                        @foreach ($this->subjects as $subject)
                            <option value="{{ $subject }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <flux:input type="date" wire:model="form.held_on" :label="__('Date it happened')" badge="required" />
            </div>
            <flux:input type="url" wire:model="form.live_url" :label="__('Live stream link')" placeholder="https://youtube.com/live/…" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Cover image (optional - the first photo is used otherwise)')" />
            <x-form.rich-text wire:model="form.description" name="form.description" :label="__('Description')" :placeholder="__('e.g. Highlights from this morning\'s Mass and the blessing of the new altar servers')" />
        </flux:card>

        <x-form.image-slot name="photos" :label="__('Photos')" :description="__('Pick as many as you like from the image library. They show on the post in this order.')" :images="$this->slotImages('photos')" multiple />

        <x-form.video-slot name="videos" :label="__('YouTube videos')" :description="__('Add the video to the video library first, then pick it here.')" :videos="$this->slotVideos('videos')" multiple />

        <flux:card>
            <flux:switch wire:model="form.status" :label="__('Published')" :description="__('A published post shows every photo and video picked into it.')" />
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$mediaPost ? $gateModify : $gateCreate" type="submit" variant="primary" icon="check">{{ __('Save media post') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
    <livewire:livewire.library.video-picker />
</div>
