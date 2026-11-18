<?php

use App\Enums\ClergyGroupEnum;
use App\Models\Clergy;
use App\Models\LiturgicalDay;
use App\Models\MassOccurrence;
use App\Services\BlogService;
use App\Services\VideoLibraryService;
use App\Traits\WithRecordEditor;
use App\Traits\WithVideoPicker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * One Mass's homily: title, card line, text, who preached, the livestream link
 * and the recording from the video library. Only the homily columns are
 * written - the Mass itself is changed on the Mass schedule.
 *
 * The recording is a slot as well as video_id: the usage row is what stops the
 * library deleting a video a homily still plays.
 */
new class extends Component
{
    use WithRecordEditor, WithVideoPicker {
        WithRecordEditor::rules as editorFormRules;
    }

    public MassOccurrence $occurrence;

    public function mount(): void
    {
        $this->loadEditor('mass.homilies', $this->occurrence);
        $this->loadVideoSlots($this->occurrence);

        // A new homily starts from the day's liturgy: its Gospel theme, else
        // the day's title, as a title to keep or change.
        if (blank($this->form['homily_title'] ?? null) && $day = $this->liturgy) {
            $this->form['homily_title'] = 'Homily: '.($day->gospel_theme ?: $day->title);
        }

        kSetSiteTitle('mass', 'homilies', 'edit');
    }

    protected function videoSlots(): array
    {
        return ['homily' => ['multiple' => false]];
    }

    /**
     * Whoever is serving now - the parish's priests and deacons, and the
     * current bishop and pope, whose homilies are posted too - but none of
     * the past ones on the Clergy page. A homily already naming
     * somebody who has since moved on keeps them, so an old homily still
     * reads right when it is edited.
     */
    #[Computed]
    public function clergy(): Collection
    {
        $current = $this->form['homilist_id'] ?? null;

        return Clergy::query()->with('user:id,name,vocation')
            ->where(fn ($query) => $query
                ->where('clergy_group', ClergyGroupEnum::CURRENT)
                ->when($current, fn ($query) => $query->orWhereKey($current)))
            ->inFlowOrder()
            ->get();
    }

    #[Computed]
    public function liturgy(): ?LiturgicalDay
    {
        return $this->occurrence->liturgicalDay();
    }

    protected function rules(): array
    {
        return [
            ...$this->editorFormRules(),
            ...$this->videoPickerRules(),
        ];
    }

    protected function editorModel(): string
    {
        return MassOccurrence::class;
    }

    protected function editorSubject(): string
    {
        return 'homily';
    }

    /**
     * There is no "new homily": a homily belongs to a Mass already on the
     * schedule, so the list is where one is started.
     */
    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.mass.homilies', 'create' => 'admin.mass.homilies', 'edit' => 'admin.mass.homilies.edit'];
    }

    protected function editorDefaults(): array
    {
        return [
            'homily_title' => '', 'homily_summary' => '', 'homily' => '', 'homily_image' => null, 'homilist_id' => null,
            'live_url' => '', 'homily_published' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'homily_title' => ['nullable', 'required_if:form.homily_published,true', 'string', 'max:190'],
            'homily_summary' => ['nullable', 'string', 'max:500'],
            'homily' => ['nullable', 'string', 'max:50000'],
            'homily_image' => ['nullable', 'string', 'max:500'],
            'homilist_id' => ['nullable', 'integer', Rule::in($this->clergy->pluck('id')->all())],
            'live_url' => ['nullable', 'url', 'starts_with:https://', 'max:500'],
            'homily_published' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->homily = filled($record->homily) ? app(BlogService::class)->sanitize((string) $record->homily) : null;
        $record->video_id = $this->videoId('homily');

        if ($this->slotsChanged($record)) {
            $record->updated_at = now();
        }
    }

    protected function editorAfterSave(Model $record, bool $creating): void
    {
        $this->syncVideoSlots($record);
    }

    /**
     * The recording's usage row out of step with the slot - an old Mass whose
     * column matched before the usage rows were written. Touching updated_at
     * makes it a change, so the save is not answered with "no changes".
     */
    protected function slotsChanged(Model $record): bool
    {
        return $this->videoIds('homily') !== app(VideoLibraryService::class)->usedVideoIds($record, 'homily');
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $occurrence->homily_title ? __('Edit homily') : __('Add homily') }}</flux:heading>
            <flux:text class="mt-1">{{ $occurrence->label() }}@if ($occurrence->title) · {{ $occurrence->title }}@endif</flux:text>
        </div>
        <div class="flex gap-2">
            @if ($occurrence->hasPublicHomily())
                <flux:button :href="route('mass.homily', $occurrence)" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View') }}</flux:button>
            @endif
            <flux:button :href="route('admin.mass.homilies')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to homilies') }}</flux:button>
        </div>
    </div>

    @if ($this->liturgy)
        <flux:callout icon="book-open" color="lime">
            <flux:callout.heading>{{ $this->liturgy->title }}</flux:callout.heading>
            <flux:callout.text>
                {{ collect([$this->liturgy->first_reading, $this->liturgy->psalm, $this->liturgy->second_reading, $this->liturgy->gospel])->filter()->join(' · ') }}
                @if ($this->liturgy->gospel_theme)<span class="block italic">{{ $this->liturgy->gospel_theme }}</span>@endif
            </flux:callout.text>
        </flux:callout>
    @else
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.text>{{ __('No liturgy has been entered for this date. Add it under Liturgical days and it shows here and on the homily.') }}</flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('The homily') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.homily_title" :label="__('Title')" class="sm:col-span-2" :placeholder="__('e.g. Homily: the widow\'s mite')" />
                <flux:select wire:model="form.homilist_id" :label="__('Preached by')">
                    <flux:select.option value="">{{ __('Not named') }}</flux:select.option>
                    @foreach ($this->clergy as $person)
                        <flux:select.option :value="$person->id">{{ $person->displayName() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input wire:model="form.homily_summary" :label="__('One line for the card')" :placeholder="__('e.g. God does not measure what we give, but what we keep back.')" />
            <x-form.rich-text wire:model="form.homily" name="form.homily" :label="__('Text (optional)')" :placeholder="__('The homily, or notes from it')" />
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('Watch') }}</flux:heading>
            <flux:input wire:model="form.live_url" type="url" :label="__('Livestream link (optional)')" placeholder="https://" :description:trailing="__('The YouTube or Facebook live address for this Mass.')" />
            <x-form.video-slot name="homily" :label="__('Recording')" :videos="$this->slotVideos('homily')" />
            <x-parish.image-pick key="homily_image" :value="$form['homily_image'] ?? null" :label="__('Cover picture (optional - shown when there is no recording, and on the card)')" />
        </flux:card>

        <flux:card>
            <flux:switch wire:model="form.homily_published" :label="__('Published')" :description="$occurrence->mass_date->isAfter(kParishNow()->endOfDay())
                ? __('This Mass is on :date. Once published, it shows from that day.', ['date' => $occurrence->mass_date->format('j M Y')])
                : __('Shown under Homilies & reflections.')" />
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit" variant="primary">{{ __('Save homily') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    <livewire:livewire.library.video-picker />
    <livewire:livewire.library.image-picker />
</div>
