<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Models\Notice;
use App\Services\ActivityLogService;
use App\Services\NoticeService;
use App\Traits\WithGateProps;
use Livewire\Component;

/**
 * Write or edit a parish announcement.
 *
 * Its own page rather than a modal on the queue: the body is a rich-text editor,
 * which is wire:ignore'd once drawn, and a modal drew it while the form was still
 * empty and then swapped the whole array out underneath it on every open. The
 * editor kept what was typed and the server never received it. Here the record is
 * loaded before the first render, and the body is a property of its own.
 *
 * A parish notice written by a reviewer is approved as it is saved - the person
 * with approval rights is the one writing it.
 */
new class extends Component
{
    use WithGateProps;

    public ?Notice $notice = null;

    public string $title = '';

    public string $excerpt = '';

    public string $body = '';

    public bool $is_pinned = false;

    public ?string $publish_at = null;

    public ?string $expires_at = null;

    public function mount(): void
    {
        // Society notices are edited by their officers and only reviewed here.
        abort_if($this->notice && $this->notice->society_id !== null, 404);

        if ($this->notice) {
            $form = app(NoticeService::class)->formValues($this->notice);

            $this->fill([...$form, 'is_pinned' => (bool) $this->notice->is_pinned]);
        }

        kSetSiteTitle('parish', 'notices', $this->notice ? 'edit announcement' : 'new announcement');
        $this->setPageGate('parish.notices', $this->notice ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);
    }

    protected function rules(): array
    {
        return app(NoticeService::class)->formRules(isNew: ! $this->notice);
    }

    protected function validationAttributes(): array
    {
        return ['body' => 'announcement', 'publish_at' => 'publish date', 'expires_at' => 'take-down date'];
    }

    public function save()
    {
        $this->checkGate($this->notice ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);
        $this->validate();

        $service = app(NoticeService::class);
        $isNew = ! $this->notice;

        $saved = $service->saveDraft(auth()->user(), $service->formAttributes([
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'body' => $this->body,
            'image' => $this->notice?->image,
            'publish_at' => $this->publish_at,
            'expires_at' => $this->expires_at,
        ]), $this->notice, null, submit: true);

        // Pinning is set on whichever row ends up live - the original, when this
        // edit went through as a revision.
        $live = $service->approve($saved, auth()->user());
        $live->is_pinned = $this->is_pinned;

        $activity = app(ActivityLogService::class);
        $affected = $activity->affectedColumns($live);
        $live->save();

        $activity->logActivity(
            $isNew ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE,
            " announcement: {$live->title}",
            $affected,
            model: $live,
        );

        $this->respondSuccess(__('Announcement published.'));

        return $this->redirectRoute('admin.parish.notices', ['view' => 'all'], navigate: true);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $notice ? __('Edit announcement') : __('Parish announcement') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Published as soon as it is saved, from its publication date.') }}</flux:text>
        </div>
        <flux:button :href="route('admin.parish.notices', ['view' => 'all'])" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to announcements') }}</flux:button>
    </div>

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <flux:card class="space-y-4">
            <flux:input wire:model="title" :label="__('Title')" badge="required" :placeholder="__('e.g. Parish bazaar this Sunday')" />
            <flux:input wire:model="excerpt" :label="__('Short summary')" :placeholder="__('One line shown on the announcements list')" />
            <x-form.rich-text wire:model="body" name="body" :label="__('Announcement')" :placeholder="__('Write the announcement…')" />
            <flux:error name="body" />
        </flux:card>

        <div class="space-y-6">
            <flux:card class="space-y-4">
                <flux:input type="datetime-local" wire:model="publish_at" :min="$notice ? null : kParishNow()->format('Y-m-d\TH:i')" :label="__('Publish from')" :description="__('Leave empty to publish now.')" />
                <flux:input type="datetime-local" wire:model="expires_at" :min="kParishNow()->format('Y-m-d\TH:i')" :label="__('Take down after')" :description="__('Leave empty to keep it up.')" />
                <flux:switch wire:model="is_pinned" :label="__('Pin to the top')" />
            </flux:card>
        </div>

        <x-util.floating-actions class="lg:col-span-2">
            <x-dashboard.gate.button :gate="$pageGate" :level="$notice ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Publish') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>
</div>
