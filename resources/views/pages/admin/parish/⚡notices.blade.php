<?php

use App\Enums\GateAccessEnum;
use App\Enums\StatusNotice;
use App\Models\Notice;
use App\Services\NoticeService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Announcements: the review queue for society submissions and revisions, and
 * the parish's own notices. Approving a revision copies its wording onto the
 * live notice in one step; rejecting needs a reason the officer will see.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $view = 'queue';

    public ?int $noticeId = null;

    /** @var array<string, mixed> */
    public array $notice = [];

    public ?int $rejectId = null;

    public string $rejectReason = '';

    public ?int $previewId = null;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'notices');
        $this->setPageGate('parish.notices');
    }

    #[Computed]
    public function queue()
    {
        return Notice::query()->where('status', StatusNotice::SUBMITTED)->with('society', 'submittedBy:id,name', 'original')->oldest('updated_at')->get();
    }

    #[Computed]
    public function notices()
    {
        return Notice::query()->whereNull('revision_of')->whereIn('status', [StatusNotice::APPROVED, StatusNotice::DRAFT, StatusNotice::REJECTED])
            ->with('society')->latest('id')->paginate(20);
    }

    #[Computed]
    public function preview(): ?Notice
    {
        return $this->previewId ? Notice::query()->with('original')->find($this->previewId) : null;
    }

    public function show(int $id): void
    {
        $this->previewId = $id;
        Flux::modal('previewModal')->show();
    }

    public function approve(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY, __('You cannot approve announcements.'));

        $notice = Notice::query()->where('status', StatusNotice::SUBMITTED)->findOrFail($id);
        app(NoticeService::class)->approve($notice, auth()->user());

        Flux::modal('previewModal')->close();
        unset($this->queue, $this->notices);

        return $this->respondSuccess(__('Approved. It is live from its publication date.'));
    }

    public function startReject(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->rejectId = $id;
        $this->reset('rejectReason');
        Flux::modal('previewModal')->close();
        Flux::modal('rejectModal')->show();
    }

    public function reject(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate(['rejectReason' => ['required', 'string', 'max:255']], [], ['rejectReason' => 'reason']);

        $notice = Notice::query()->where('status', StatusNotice::SUBMITTED)->findOrFail($this->rejectId);
        app(NoticeService::class)->reject($notice, auth()->user(), $this->rejectReason);

        Flux::modal('rejectModal')->close();
        unset($this->queue);

        return $this->respondSuccess(__('Returned to the submitter with your reason.'));
    }

    public function create(): void
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->resetValidation();
        $this->reset('noticeId');
        $this->notice = ['title' => '', 'excerpt' => '', 'body' => '', 'image' => null, 'is_pinned' => false, 'publish_at' => null, 'expires_at' => null];

        Flux::modal('noticeModal')->show();
    }

    public function edit(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $record = Notice::query()->whereNull('society_id')->findOrFail($id);

        $this->resetValidation();
        $this->noticeId = $record->id;
        $this->notice = [
            'title' => $record->title,
            'excerpt' => $record->excerpt,
            'body' => $record->body,
            'image' => $record->image,
            'is_pinned' => $record->is_pinned,
            'publish_at' => $record->publish_at?->setTimezone(kParishTimezone())->format('Y-m-d\TH:i'),
            'expires_at' => $record->expires_at?->setTimezone(kParishTimezone())->format('Y-m-d\TH:i'),
        ];

        Flux::modal('noticeModal')->show();
    }

    /**
     * A parish notice written by a reviewer is approved as it is saved - the
     * person with approval rights is the one writing it.
     */
    public function save(): bool
    {
        $this->checkGate($this->noticeId ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);

        $this->validate([
            'notice.title' => ['required', 'string', 'max:190'],
            'notice.excerpt' => ['nullable', 'string', 'max:255'],
            'notice.body' => ['required', 'string', 'max:20000'],
            'notice.publish_at' => ['nullable', 'date'],
            'notice.expires_at' => ['nullable', 'date', 'after:notice.publish_at'],
        ], [], ['notice.title' => 'title', 'notice.body' => 'announcement']);

        $service = app(NoticeService::class);
        $record = $this->noticeId ? Notice::query()->whereNull('society_id')->findOrFail($this->noticeId) : null;

        $saved = $service->saveDraft(auth()->user(), [
            ...$this->notice,
            'publish_at' => filled($this->notice['publish_at']) ? kParishDate($this->notice['publish_at']) : null,
            'expires_at' => filled($this->notice['expires_at']) ? kParishDate($this->notice['expires_at']) : null,
        ], $record, null, submit: true);

        // Pinning is set on whichever row ends up live - the original, when this
        // edit went through as a revision.
        $live = $service->approve($saved, auth()->user());
        $live->is_pinned = (bool) $this->notice['is_pinned'];
        $live->save();

        Flux::modal('noticeModal')->close();
        unset($this->notices);

        return $this->respondSuccess(__('Announcement published.'));
    }

    public function archive(int $id): bool
    {
        $this->checkGate(GateAccessEnum::FULL);

        $record = Notice::query()->findOrFail($id);
        $record->status = StatusNotice::ARCHIVED;
        $record->save();

        unset($this->notices);

        return $this->respondSuccess(__('Taken down.'));
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <flux:radio.group wire:model.live="view" variant="segmented" class="max-w-sm">
            <flux:radio value="queue" :label="__('Review queue (:count)', ['count' => $this->queue->count()])" />
            <flux:radio value="all" :label="__('Announcements')" />
        </flux:radio.group>
        <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Parish announcement') }}</x-dashboard.gate.button>
    </div>

    @if ($view === 'queue')
        <flux:card class="space-y-3">
            @forelse ($this->queue as $item)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 dark:border-white/10" wire:key="queue-{{ $item->id }}">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $item->title }} @if ($item->revision_of)<flux:badge size="sm" color="amber">{{ __('Revision of a live notice') }}</flux:badge>@endif</p>
                        <p class="text-xs text-slate-500">{{ $item->society?->name ?? __('Parish') }} · {{ $item->submittedBy?->name }} · {{ $item->updated_at->diffForHumans() }}</p>
                    </div>
                    <div class="flex gap-2">
                        <flux:button size="sm" wire:click="show({{ $item->id }})">{{ __('Review') }}</flux:button>
                    </div>
                </div>
            @empty
                <x-parish.empty icon="check-circle" :title="__('Nothing waiting for review')" class="border-none bg-transparent" />
            @endforelse
        </flux:card>
    @else
        <flux:card>
            <flux:table :paginate="$this->notices">
                <flux:table.columns>
                    <flux:table.column>{{ __('Title') }}</flux:table.column>
                    <flux:table.column>{{ __('From') }}</flux:table.column>
                    <flux:table.column>{{ __('Window') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->notices as $item)
                        <flux:table.row wire:key="notice-{{ $item->id }}">
                            <flux:table.cell class="font-medium">@if ($item->is_pinned)<flux:icon.bookmark variant="mini" class="inline text-lime-600" />@endif {{ $item->title }}</flux:table.cell>
                            <flux:table.cell>{{ $item->society?->name ?? __('Parish') }}</flux:table.cell>
                            <flux:table.cell class="text-sm">{{ $item->publish_at?->setTimezone(kParishTimezone())->format('j M') ?? __('Now') }} – {{ $item->expires_at?->setTimezone(kParishTimezone())->format('j M') ?? '…' }}</flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$item->status" /></flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                    <flux:menu>
                                        @if (! $item->society_id)
                                            <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $item->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                        @endif
                                        <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="archive-box" wire:click="archive({{ $item->id }})">{{ __('Take down') }}</x-dashboard.gate.menu-item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif

    <flux:modal name="previewModal" class="md:w-3xl">
        @if ($this->preview)
            <div class="space-y-4">
                <flux:heading size="lg">{{ $this->preview->title }}</flux:heading>
                @if ($this->preview->original)
                    <flux:callout icon="information-circle">{{ __('This replaces the live wording of “:title” once approved. The live version stays up until then.', ['title' => $this->preview->original->title]) }}</flux:callout>
                @endif
                <div class="rich-prose max-h-[50vh] overflow-y-auto rounded-xl border border-slate-200 p-4 dark:border-white/10">{!! $this->preview->body !!}</div>
                <div class="flex justify-end gap-2">
                    <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" variant="danger" wire:click="startReject({{ $this->preview->id }})">{{ __('Return with reason') }}</x-dashboard.gate.button>
                    <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" variant="primary" wire:click="approve({{ $this->preview->id }})">{{ __('Approve') }}</x-dashboard.gate.button>
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="rejectModal" class="modal-md">
        <form wire:submit="reject" class="space-y-4">
            <flux:heading size="lg">{{ __('Return to submitter') }}</flux:heading>
            <flux:textarea wire:model="rejectReason" :label="__('Reason (the officer will see this)')" rows="3" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Return') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="noticeModal" class="md:w-3xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $noticeId ? __('Edit announcement') : __('Parish announcement') }}</flux:heading>
            <flux:input wire:model="notice.title" :label="__('Title')" badge="required" />
            <flux:input wire:model="notice.excerpt" :label="__('Short summary')" />
            <x-form.rich-text wire:model="notice.body" :label="__('Announcement')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="datetime-local" wire:model="notice.publish_at" :label="__('Publish from')" />
                <flux:input type="datetime-local" wire:model="notice.expires_at" :label="__('Take down after')" />
            </div>
            <flux:switch wire:model="notice.is_pinned" :label="__('Pin to the top')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Publish') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
