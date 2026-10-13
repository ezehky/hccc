<?php

use App\Enums\StatusActivity;
use App\Models\ImageFolder;
use App\Models\ParishEvent;
use App\Models\Society;
use App\Models\Video;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Parish events. Whether an event is happening (scheduled, postponed,
 * cancelled) is kept apart from whether it is published, so a cancellation
 * stays visible as a cancellation instead of the event quietly vanishing.
 */
new class extends Component
{
    use WithPagination, WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'events');
        $this->setPageGate('parish.events');
    }

    #[Computed]
    public function events()
    {
        return ParishEvent::query()->with('society')->orderByDesc('starts_at')->paginate(20);
    }

    #[Computed]
    public function options(): array
    {
        return [
            'societies' => Society::query()->orderBy('name')->get(['id', 'name']),
            'albums' => ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']),
            'videos' => Video::query()->latest('id')->limit(100)->get(['id', 'title']),
        ];
    }

    protected function editorModel(): string
    {
        return ParishEvent::class;
    }

    protected function editorSubject(): string
    {
        return 'event';
    }

    protected function editorDefaults(): array
    {
        return [
            'title' => '', 'summary' => '', 'description' => '', 'starts_at' => '', 'ends_at' => '', 'location' => '',
            'image' => null, 'society_id' => null, 'image_folder_id' => null, 'video_id' => null,
            'event_status' => StatusActivity::SCHEDULED->value, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'summary' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:form.starts_at'],
            'location' => ['nullable', 'string', 'max:190'],
            'image' => ['nullable', 'string', 'max:500'],
            'society_id' => ['nullable', 'integer'],
            'image_folder_id' => ['nullable', 'integer'],
            'video_id' => ['nullable', 'integer'],
            'event_status' => ['required', Rule::enum(StatusActivity::class)],
            'status' => ['boolean'],
        ];
    }

    /**
     * The form's times are parish wall-clock times; the columns hold instants.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->starts_at = kParishDate($this->form['starts_at']);
        $record->ends_at = filled($this->form['ends_at']) ? kParishDate($this->form['ends_at']) : null;
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);
    }

    protected function afterEditorChange(): void
    {
        unset($this->events);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add event') }}</x-dashboard.gate.button>
        </div>
        <flux:table :paginate="$this->events">
            <flux:table.columns>
                <flux:table.column>{{ __('When') }}</flux:table.column>
                <flux:table.column>{{ __('Event') }}</flux:table.column>
                <flux:table.column>{{ __('Happening') }}</flux:table.column>
                <flux:table.column>{{ __('Published') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->events as $event)
                    <flux:table.row wire:key="event-{{ $event->id }}">
                        <flux:table.cell class="whitespace-nowrap">{{ $event->starts_at->setTimezone(kParishTimezone())->format('D j M Y, g:i a') }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $event->title }}@if ($event->society)<span class="block text-xs text-slate-500">{{ $event->society->name }}</span>@endif</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$event->event_status" /></flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$event->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $event->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $event->id }})">{{ $event->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $event->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('No events yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit event') : __('Add event') }}</flux:heading>
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" />
            <flux:input wire:model="form.summary" :label="__('Summary')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="datetime-local" wire:model="form.starts_at" :label="__('Starts (parish time)')" badge="required" />
                <flux:input type="datetime-local" wire:model="form.ends_at" :label="__('Ends')" />
            </div>
            <flux:input wire:model="form.location" :label="__('Location')" />
            <flux:textarea wire:model="form.description" :label="__('Description')" rows="4" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:select wire:model="form.society_id" :label="__('Society')">
                    <flux:select.option value="">{{ __('Parish') }}</flux:select.option>
                    @foreach ($this->options['societies'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="form.image_folder_id" :label="__('Album')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['albums'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="form.video_id" :label="__('Video')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['videos'] as $item)<flux:select.option :value="$item->id">{{ $item->title }}</flux:select.option>@endforeach
                </flux:select>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.event_status" :label="__('Happening?')">
                    @foreach (StatusActivity::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Published')" /></div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this event?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep a record that it was cancelled, mark it cancelled instead.') }}
    </x-dashboard.confirm-modal>

    <livewire:livewire.library.image-picker />
</div>
