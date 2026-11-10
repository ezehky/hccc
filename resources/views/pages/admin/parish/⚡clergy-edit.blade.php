<?php

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Enums\VocationEnum;
use App\Models\Clergy;
use App\Models\User;
use App\Services\BlogService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Add or edit one clergy profile. A priest or deacon with an account is found
 * and linked, and his name and photograph come from it; a priest of the
 * parish's past is entered by name.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Clergy $clergy = null;

    public function mount(): void
    {
        $this->loadEditor('parish.clergy', $this->clergy);

        kSetSiteTitle('parish', 'clergy', $this->clergy ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return Clergy::class;
    }

    protected function editorSubject(): string
    {
        return 'clergy profile';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.clergy', 'create' => 'admin.parish.clergy.create', 'edit' => 'admin.parish.clergy.edit'];
    }

    protected function editorDefaults(): array
    {
        return [
            'user_id' => null, 'title' => '', 'full_name' => '', 'position' => '', 'clergy_rank' => ClergyRankEnum::PRIEST->value, 'clergy_group' => ClergyGroupEnum::CURRENT->value,
            'bio' => '', 'image' => null, 'tenure_start' => '', 'tenure_end' => '', 'flow_order' => 1, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:60'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('vocation', [VocationEnum::PRIEST->value, VocationEnum::DEACON->value])],
            'full_name' => ['required_without:form.user_id', 'nullable', 'string', 'max:190'],
            'position' => ['nullable', 'string', 'max:120'],
            'clergy_rank' => ['required', Rule::enum(ClergyRankEnum::class)],
            'clergy_group' => ['required', Rule::enum(ClergyGroupEnum::class)],
            'bio' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:500'],
            'tenure_start' => ['nullable', 'string', 'max:20'],
            'tenure_end' => ['nullable', 'string', 'max:20'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    #[Computed]
    public function linked(): ?User
    {
        return filled($this->form['user_id'] ?? null) ? User::query()->find($this->form['user_id']) : null;
    }

    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        if ($slot === 'clergy') {
            $this->form['user_id'] = $id;
            unset($this->linked);
        }
    }

    #[On('personCleared')]
    public function whenPersonCleared(string $slot): void
    {
        if ($slot === 'clergy') {
            $this->form['user_id'] = null;
            unset($this->linked);
        }
    }

    /**
     * A linked profile keeps no copy of the name: it is read from the account,
     * so a correction there is a correction everywhere. The biography is editor
     * HTML, cleaned the way a post body is.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        if ($record->user_id) {
            $record->full_name = null;
        }

        $record->bio = filled($record->bio) ? app(BlogService::class)->sanitize($record->bio) : null;
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $clergy ? __('Edit profile') : __('Add profile') }}</flux:heading>
        </div>
        <flux:button :href="route('admin.parish.clergy')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to clergy') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('Who') }}</flux:heading>
            @if ($this->linked)
                <flux:callout icon="link" color="lime">
                    <flux:callout.text>{{ __('Linked to :name (:number). Name and photograph come from the account.', ['name' => $this->linked->name, 'number' => $this->linked->member_number]) }}</flux:callout.text>
                </flux:callout>
            @endif
            <livewire:livewire.person-picker slot="clergy" :vocations="[VocationEnum::PRIEST->value, VocationEnum::DEACON->value]" :picked-id="$form['user_id'] ?? null" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.title" :label="__('Title (optional)')" :placeholder="$this->linked?->vocation->title() ?? __('e.g. Very Rev. Msgr.')" :description="__('Only if different from the usual form.')" />
                @unless ($this->linked)
                    <flux:input wire:model="form.full_name" :label="__('Or, someone without an account: full name')" class="sm:col-span-2" :placeholder="__('e.g. John Okafor')" />
                @endunless
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.position" :label="__('Position')" :placeholder="__('e.g. Parish Priest')" />
                <flux:select wire:model="form.clergy_rank" :label="__('Rank')" :description="__('The filter they are listed under on the Clergy page.')">
                    @foreach (ClergyRankEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ __($case->label()) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.clergy_group" :label="__('Serving')" :description="__('Past ones are listed under them.')">
                    @foreach (ClergyGroupEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ __($case->label()) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.tenure_start" :label="__('From')" :description="__('A year is fine')" :placeholder="__('e.g. 2019')" />
                <flux:input wire:model="form.tenure_end" :label="__('Until')" :placeholder="__('Leave empty if still serving')" />
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
            </div>
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" :label="__('Photograph')" />
            <x-form.rich-text wire:model="form.bio" name="form.bio" :label="__('Approved biography')" :placeholder="__('A short, approved biography')" />
            <flux:switch wire:model="form.status" :label="__('Published')" />
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$clergy ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save profile') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.image-picker />
</div>
