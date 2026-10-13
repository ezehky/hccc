<?php

use App\Enums\StatusDefault;
use App\Enums\StatusNotice;
use App\Models\Notice;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\Zone;
use App\Services\NoticeService;
use App\Services\SocietyService;
use App\Traits\WithFormResponseMessage;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The society dashboard, for a President or Secretary.
 *
 * Every record this page touches is looked up through the active society, and
 * the active society is re-checked against the account's own offices on every
 * request - so a society id typed into the URL, or a member id from another
 * society, finds nothing. Officers can add and edit members and draft and
 * submit announcements; publishing is never theirs to do.
 */
new class extends Component
{
    use WithFormResponseMessage, WithPagination;

    #[Url]
    public ?int $society = null;

    #[Url]
    public string $tab = 'members';

    /** @var array<string, mixed> */
    public array $member = [];

    public ?int $memberId = null;

    /** @var array<string, mixed> */
    public array $notice = [];

    public ?int $noticeId = null;

    public string $search = '';

    public function mount(): void
    {
        $societies = app(SocietyService::class)->societiesFor(auth()->user());

        abort_if($societies->isEmpty(), 404);

        if (! $societies->contains('id', $this->society)) {
            $this->society = $societies->first()->id;
        }

        kSetSiteTitle('society');
    }

    #[Computed]
    public function societies(): Collection
    {
        return app(SocietyService::class)->societiesFor(auth()->user());
    }

    /**
     * The active society, re-authorized on every request.
     */
    #[Computed]
    public function active(): Society
    {
        app(SocietyService::class)->authorize(auth()->user(), (int) $this->society);

        return $this->societies->firstWhere('id', $this->society);
    }

    #[Computed]
    public function members()
    {
        return $this->active->members()
            ->with('zone')
            ->when($this->search, fn ($query) => $query->where('full_name', 'like', '%'.$this->search.'%'))
            ->orderBy('full_name')
            ->paginate(20);
    }

    #[Computed]
    public function notices(): Collection
    {
        return $this->active->notices()->with('original')->latest('id')->limit(30)->get();
    }

    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->active()->orderBy('name')->get(['id', 'name']);
    }

    public function updatedSociety(): void
    {
        unset($this->active, $this->members, $this->notices);
        $this->resetPage();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // MEMBERS

    public function addMember(): void
    {
        $this->resetValidation();
        $this->reset('memberId');
        $this->member = ['full_name' => '', 'phone' => '', 'email' => '', 'zone_id' => null, 'joined_on' => null, 'status' => true];

        Flux::modal('memberModal')->show();
    }

    public function editMember(int $id): void
    {
        $record = $this->active->members()->findOrFail($id);

        $this->resetValidation();
        $this->memberId = $record->id;
        $this->member = [
            'full_name' => $record->full_name,
            'phone' => $record->phone,
            'email' => $record->email,
            'zone_id' => $record->zone_id,
            'joined_on' => $record->joined_on?->format('Y-m-d'),
            'status' => $record->status->isActive(),
        ];

        Flux::modal('memberModal')->show();
    }

    public function saveMember(): bool
    {
        $this->validate([
            'member.full_name' => ['required', 'string', 'max:190'],
            'member.phone' => ['nullable', 'string', 'max:40'],
            'member.email' => ['nullable', 'email', 'max:190'],
            'member.zone_id' => ['nullable', Rule::exists(Zone::class, 'id')],
            'member.joined_on' => ['nullable', 'date'],
        ], [], ['member.full_name' => 'name']);

        $society = $this->active;

        $duplicate = app(SocietyService::class)->duplicateMember($society, $this->member['full_name'], $this->member['phone'] ?: null, $this->memberId);
        $this->respondError(__(':name is already on this roster.', ['name' => $this->member['full_name']]), (bool) $duplicate, field: 'member.full_name');

        $record = $this->memberId ? $society->members()->findOrFail($this->memberId) : new SocietyMember(['society_id' => $society->id, 'added_by' => auth()->id()]);

        $record->fill([
            'full_name' => trim($this->member['full_name']),
            'phone' => $this->member['phone'] ?: null,
            'email' => $this->member['email'] ?: null,
            'zone_id' => $this->member['zone_id'] ?: null,
            'joined_on' => $this->member['joined_on'] ?: null,
            'status' => StatusDefault::from((int) $this->member['status']),
        ]);
        $record->save();

        Flux::modal('memberModal')->close();
        unset($this->members);

        return $this->respondSuccess(__('Member saved.'));
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // NOTICES

    public function newNotice(): void
    {
        $this->resetValidation();
        $this->reset('noticeId');
        $this->notice = ['title' => '', 'excerpt' => '', 'body' => '', 'publish_at' => null, 'expires_at' => null];

        Flux::modal('noticeModal')->show();
    }

    public function editNotice(int $id): void
    {
        $record = $this->active->notices()->findOrFail($id);

        $this->respondError(__('A notice in review cannot be edited until the reviewer has decided.'), $record->status->isSubmitted());

        $this->resetValidation();
        $this->noticeId = $record->id;
        $this->notice = [
            'title' => $record->title,
            'excerpt' => $record->excerpt,
            'body' => $record->body,
            'publish_at' => $record->publish_at?->setTimezone(kParishTimezone())->format('Y-m-d\TH:i'),
            'expires_at' => $record->expires_at?->setTimezone(kParishTimezone())->format('Y-m-d\TH:i'),
        ];

        Flux::modal('noticeModal')->show();
    }

    public function saveNotice(bool $submit = false): bool
    {
        $this->validate([
            'notice.title' => ['required', 'string', 'max:190'],
            'notice.excerpt' => ['nullable', 'string', 'max:255'],
            'notice.body' => ['required', 'string', 'max:20000'],
            'notice.publish_at' => ['nullable', 'date'],
            'notice.expires_at' => ['nullable', 'date', 'after:notice.publish_at'],
        ], [], ['notice.title' => 'title', 'notice.body' => 'announcement']);

        $record = $this->noticeId ? $this->active->notices()->findOrFail($this->noticeId) : null;

        app(NoticeService::class)->saveDraft(auth()->user(), [
            ...$this->notice,
            'publish_at' => filled($this->notice['publish_at']) ? kParishDate($this->notice['publish_at']) : null,
            'expires_at' => filled($this->notice['expires_at']) ? kParishDate($this->notice['expires_at']) : null,
        ], $record, $this->active->id, $submit);

        Flux::modal('noticeModal')->close();
        unset($this->notices);

        return $this->respondSuccess($submit ? __('Submitted for review. It goes live once approved.') : __('Draft saved.'));
    }

    public function submitNotice(int $id): bool
    {
        $record = $this->active->notices()->findOrFail($id);

        $this->respondError(__('Only a draft or a returned notice can be submitted.'), ! \in_array($record->status, [StatusNotice::DRAFT, StatusNotice::REJECTED], true));

        $record->status = StatusNotice::SUBMITTED;
        $record->save();

        unset($this->notices);

        return $this->respondSuccess(__('Submitted for review.'));
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-heading font-bold">{{ $this->active->name }}</flux:heading>
            <flux:text class="mt-1">{{ __('Your society roster and announcements. The roster is private to your society.') }}</flux:text>
        </div>
        @if ($this->societies->count() > 1)
            <div class="w-full max-w-xs">
                <flux:select wire:model.live="society" :label="__('Society')">
                    @foreach ($this->societies as $item)
                        <flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    <flux:radio.group wire:model.live="tab" variant="segmented" class="max-w-sm">
        <flux:radio value="members" :label="__('Members')" />
        <flux:radio value="notices" :label="__('Announcements')" />
    </flux:radio.group>

    @if ($tab === 'members')
        <flux:card class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search members')" class="sm:max-w-xs" />
                <flux:button variant="primary" icon="plus" wire:click="addMember">{{ __('Add member') }}</flux:button>
            </div>
            @if ($this->members->isEmpty())
                <x-parish.empty icon="user-group" :title="__('No members on the roster yet')" class="border-none bg-transparent" />
            @else
                <flux:table :paginate="$this->members">
                    <flux:table.columns>
                        <flux:table.column>{{ __('Name') }}</flux:table.column>
                        <flux:table.column>{{ __('Phone') }}</flux:table.column>
                        <flux:table.column>{{ __('Zone') }}</flux:table.column>
                        <flux:table.column>{{ __('Status') }}</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->members as $row)
                            <flux:table.row wire:key="member-{{ $row->id }}">
                                <flux:table.cell class="font-medium">{{ $row->full_name }}</flux:table.cell>
                                <flux:table.cell>{{ $row->phone ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $row->zone?->name ?? '—' }}</flux:table.cell>
                                <flux:table.cell><x-parish.status :enum="$row->status" /></flux:table.cell>
                                <flux:table.cell class="text-right"><flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editMember({{ $row->id }})" /></flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>
    @else
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:text>{{ __('Announcements go live only after the parish has approved them. Editing a live one sends a revision for approval; the live wording stays until then.') }}</flux:text>
                <flux:button variant="primary" icon="plus" wire:click="newNotice" class="shrink-0">{{ __('New announcement') }}</flux:button>
            </div>
            @forelse ($this->notices as $row)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 dark:border-white/10" wire:key="notice-{{ $row->id }}">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $row->title }} @if ($row->revision_of)<span class="text-xs text-slate-500">({{ __('revision') }})</span>@endif</p>
                        @if ($row->status->isRejected() && $row->review_note)<p class="text-sm text-red-700 dark:text-red-300">{{ __('Returned:') }} {{ $row->review_note }}</p>@endif
                    </div>
                    <div class="flex items-center gap-2">
                        <x-parish.status :enum="$row->status" />
                        @if (! $row->status->isSubmitted() && ! $row->status->isArchived())
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editNotice({{ $row->id }})" />
                        @endif
                        @if ($row->status->isDraft() || $row->status->isRejected())
                            <flux:button size="sm" wire:click="submitNotice({{ $row->id }})">{{ __('Submit') }}</flux:button>
                        @endif
                    </div>
                </div>
            @empty
                <x-parish.empty icon="megaphone" :title="__('No announcements yet')" class="border-none bg-transparent" />
            @endforelse
        </flux:card>
    @endif

    <flux:modal name="memberModal" class="modal-md">
        <form wire:submit="saveMember" class="space-y-4">
            <flux:heading size="lg">{{ $memberId ? __('Edit member') : __('Add member') }}</flux:heading>
            <flux:input wire:model="member.full_name" :label="__('Full name')" badge="required" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="member.phone" :label="__('Phone')" />
                <flux:input type="email" wire:model="member.email" :label="__('Email')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="member.zone_id" :label="__('Zone')">
                    <flux:select.option value="">{{ __('Not set') }}</flux:select.option>
                    @foreach ($this->zones as $zone)
                        <flux:select.option :value="$zone->id">{{ $zone->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="date" wire:model="member.joined_on" :label="__('Joined')" />
            </div>
            <flux:switch wire:model="member.status" :label="__('Active member')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="noticeModal" class="md:w-3xl">
        <form wire:submit="saveNotice(false)" class="space-y-4">
            <flux:heading size="lg">{{ $noticeId ? __('Edit announcement') : __('New announcement') }}</flux:heading>
            <flux:input wire:model="notice.title" :label="__('Title')" badge="required" />
            <flux:input wire:model="notice.excerpt" :label="__('Short summary')" />
            <x-form.rich-text wire:model="notice.body" :label="__('Announcement')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="datetime-local" wire:model="notice.publish_at" :label="__('Publish from (optional)')" />
                <flux:input type="datetime-local" wire:model="notice.expires_at" :label="__('Take down after (optional)')" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit">{{ __('Save draft') }}</flux:button>
                <flux:button type="button" variant="primary" wire:click="saveNotice(true)">{{ __('Submit for review') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
