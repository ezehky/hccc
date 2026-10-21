<?php

use App\Models\Notice;
use App\Models\Society;
use App\Services\NoticeService;
use App\Services\SocietyService;
use App\Traits\WithFormResponseMessage;
use Livewire\Component;

/**
 * A society officer writes or edits one of the society's announcements.
 *
 * Its own page for the same reason as the parish editor: the rich-text body
 * cannot sit in a modal that swaps its data out after the editor is drawn.
 *
 * The society comes from the URL and is checked against the account's own
 * offices; the notice is then looked up through that society, so another
 * society's notice id finds nothing. Publishing is never the officer's - a save
 * is a draft or a submission for the parish to review.
 */
new class extends Component
{
    use WithFormResponseMessage;

    public Society $society;

    public ?int $noticeId = null;

    public string $title = '';

    public string $excerpt = '';

    public string $body = '';

    public ?string $publish_at = null;

    public ?string $expires_at = null;

    public function mount(Society $society, ?int $notice = null): void
    {
        app(SocietyService::class)->authorize(auth()->user(), $society);

        if ($notice) {
            $record = $this->record($notice);

            abort_if($record->status->isSubmitted() || $record->status->isArchived(), 404);

            $this->noticeId = $record->id;
            $this->fill(app(NoticeService::class)->formValues($record));
        }

        kSetSiteTitle('society', $this->noticeId ? 'edit announcement' : 'new announcement');
    }

    /**
     * Re-checked on every request, not only in mount(): the officer may have
     * been stood down while the page was open.
     */
    protected function record(int $id): Notice
    {
        app(SocietyService::class)->authorize(auth()->user(), $this->society);

        return $this->society->notices()->findOrFail($id);
    }

    protected function rules(): array
    {
        return app(NoticeService::class)->formRules(isNew: ! $this->noticeId);
    }

    protected function validationAttributes(): array
    {
        return ['body' => 'announcement', 'publish_at' => 'publish date', 'expires_at' => 'take-down date'];
    }

    public function save(bool $submit = false)
    {
        $record = $this->noticeId ? $this->record($this->noticeId) : null;

        if (! $record) {
            app(SocietyService::class)->authorize(auth()->user(), $this->society);
        }

        $this->validate();

        $service = app(NoticeService::class);

        $service->saveDraft(auth()->user(), $service->formAttributes([
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'body' => $this->body,
            'image' => $record?->image,
            'publish_at' => $this->publish_at,
            'expires_at' => $this->expires_at,
        ]), $record, $this->society->id, $submit);

        $this->respondSuccess($submit ? __('Submitted for review. It goes live once approved.') : __('Draft saved.'));

        return $this->redirectRoute('user.society', ['society' => $this->society->id, 'tab' => 'notices'], navigate: true);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl" class="font-heading font-bold">{{ $noticeId ? __('Edit announcement') : __('New announcement') }}</flux:heading>
            <flux:text class="mt-1">{{ __(':society · goes live only after the parish has approved it.', ['society' => $society->name]) }}</flux:text>
        </div>
        <flux:button :href="route('user.society', ['society' => $society->id, 'tab' => 'notices'])" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to the society') }}</flux:button>
    </div>

    <form wire:submit="save(false)" class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <flux:card class="space-y-4">
            <flux:input wire:model="title" :label="__('Title')" badge="required" :placeholder="__('e.g. Monthly meeting moved to Saturday')" />
            <flux:input wire:model="excerpt" :label="__('Short summary')" :placeholder="__('One line shown on the announcements list')" />
            <x-form.rich-text wire:model="body" name="body" :label="__('Announcement')" :placeholder="__('Write the announcement…')" />
            <flux:error name="body" />
        </flux:card>

        <div class="space-y-6">
            <flux:card class="space-y-4">
                <flux:input type="datetime-local" wire:model="publish_at" :min="$noticeId ? null : kParishNow()->format('Y-m-d\TH:i')" :label="__('Publish from (optional)')" />
                <flux:input type="datetime-local" wire:model="expires_at" :min="kParishNow()->format('Y-m-d\TH:i')" :label="__('Take down after (optional)')" />
            </flux:card>

            <div class="flex flex-col gap-2">
                <flux:button type="button" variant="primary" wire:click="save(true)">{{ __('Submit for review') }}</flux:button>
                <flux:button type="submit">{{ __('Save draft') }}</flux:button>
            </div>
        </div>
    </form>
</div>
