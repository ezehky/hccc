<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\HarvestStageEnum;
use App\Enums\StatusActivity;
use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Models\ImageFolder;
use App\Models\Society;
use App\Models\Video;
use App\Models\Zone;
use App\Services\ActivityLogService;
use App\Services\BlogService;
use App\Traits\WithGateProps;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Add or edit one item of a harvest year's programme - a Harvest Sunday, the
 * bazaar, the final day.
 *
 * The activity is looked up through its year, so an activity id from another
 * year finds nothing.
 */
new class extends Component
{
    use WithGateProps;

    public HarvestYear $harvest;

    public ?HarvestActivity $record = null;

    /** @var array<string, mixed> */
    public array $activity = [];

    /**
     * The id arrives as activityId rather than activity: $activity is the form.
     */
    public function mount(HarvestYear $harvestYear, ?int $activityId = null): void
    {
        $this->harvest = $harvestYear;
        $this->record = $activityId ? $harvestYear->activities()->findOrFail($activityId) : null;

        $this->setPageGate('harvest', $this->record ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);
        kSetSiteTitle('harvest', (string) $harvestYear->year, $this->record ? 'edit activity' : 'new activity');

        $this->activity = $this->record
            ? [
                ...$this->record->only(['title', 'start_time', 'flow_order', 'location', 'description', 'society_id', 'zone_id', 'image_folder_id', 'video_id']),
                'description' => (string) $this->record->description,
                'activity_date' => $this->record->activity_date?->format('Y-m-d'),
                'harvest_stage' => $this->record->harvest_stage->value,
                'activity_status' => $this->record->activity_status->value,
            ]
            : [
                'title' => '', 'activity_date' => null, 'start_time' => null, 'harvest_stage' => HarvestStageEnum::PROGRAMME->value,
                'flow_order' => (int) $harvestYear->activities()->max('flow_order') + 1, 'location' => '', 'description' => '',
                'society_id' => null, 'zone_id' => null, 'image_folder_id' => null, 'video_id' => null,
                'activity_status' => StatusActivity::SCHEDULED->value,
            ];
    }

    #[Computed]
    public function options(): array
    {
        return [
            'societies' => Society::query()->societiesOnly()->orderBy('name')->get(['id', 'name']),
            'zones' => Zone::query()->inFlowOrder()->get(['id', 'name']),
            'albums' => ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']),
            'videos' => Video::query()->latest('id')->limit(100)->get(['id', 'title']),
        ];
    }

    protected function rules(): array
    {
        return [
            'activity.title' => ['required', 'string', 'max:190'],
            // A new activity is scheduled today or later; an existing one keeps
            // the date it happened on.
            'activity.activity_date' => ['nullable', 'date', ...($this->record ? [] : ['after_or_equal:'.kParishNow()->toDateString()])],
            'activity.start_time' => ['nullable', 'date_format:H:i'],
            'activity.harvest_stage' => ['required', Rule::enum(HarvestStageEnum::class)],
            'activity.flow_order' => ['required', 'integer', 'min:0'],
            'activity.location' => ['nullable', 'string', 'max:190'],
            'activity.description' => ['nullable', 'string', 'max:20000'],
            'activity.society_id' => ['nullable', 'integer', 'exists:societies,id'],
            'activity.zone_id' => ['nullable', 'integer', 'exists:zones,id'],
            'activity.image_folder_id' => ['nullable', 'integer', 'exists:image_folders,id'],
            'activity.video_id' => ['nullable', 'integer', 'exists:videos,id'],
            'activity.activity_status' => ['required', Rule::enum(StatusActivity::class)],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['activity.title' => 'title', 'activity.activity_date' => 'date'];
    }

    public function save()
    {
        $this->checkGate($this->record ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);
        $this->validate();

        $record = $this->record ?? new HarvestActivity(['harvest_year_id' => $this->harvest->id]);

        $record->fill(collect($this->activity)->map(fn ($value) => $value === '' ? null : $value)->all());
        $record->description = filled($record->description) ? app(BlogService::class)->sanitize($record->description) : null;
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 4);

        $activity = app(ActivityLogService::class);
        $affected = $record->exists ? $activity->affectedColumns($record) : null;
        $creating = ! $record->exists;

        $record->save();

        $activity->logActivity($creating ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE, " harvest {$this->harvest->year} activity: {$record->title}", $affected, model: $record);

        $this->respondSuccess(__('Activity saved.'));

        return $this->redirectRoute('admin.harvest.year', ['harvestYear' => $this->harvest, 'tab' => 'programme'], navigate: true);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $record ? __('Edit activity') : __('Add activity') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Harvest :year programme', ['year' => $harvest->year]) }}</flux:text>
        </div>
        <flux:button :href="route('admin.harvest.year', ['harvestYear' => $harvest, 'tab' => 'programme'])" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to the programme') }}</flux:button>
    </div>

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <flux:card class="space-y-4">
            <flux:input wire:model="activity.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Harvest Sunday 3 - CWO')" />
            <flux:input wire:model="activity.location" :label="__('Location')" :placeholder="__('e.g. Church grounds')" />
            <x-form.rich-text wire:model="activity.description" name="activity.description" :label="__('Description')" :placeholder="__('What happens and who it is for…')" />
        </flux:card>

        <div class="space-y-6">
            <flux:card class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
                    <flux:input type="date" wire:model="activity.activity_date" :min="$record ? null : kParishNow()->toDateString()" :label="__('Date')" />
                    <flux:input type="time" wire:model="activity.start_time" :label="__('Time')" />
                </div>
                <flux:select wire:model="activity.harvest_stage" :label="__('Stage')">
                    @foreach (HarvestStageEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.society_id" :label="__('Responsible society')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['societies'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.zone_id" :label="__('Responsible zone')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['zones'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.image_folder_id" :label="__('Album')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['albums'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.video_id" :label="__('Video')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['videos'] as $item)<flux:select.option :value="$item->id">{{ $item->title }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.activity_status" :label="__('Status')">
                    @foreach (StatusActivity::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.number-field wire:model.number="activity.flow_order" :label="__('Order')" />
            </flux:card>
        </div>

        <x-util.floating-actions class="lg:col-span-2">
            <x-dashboard.gate.button :gate="$pageGate" :level="$record ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save activity') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>
</div>
