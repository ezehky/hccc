<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Models\Image;
use App\Services\ActivityLogService;
use App\Services\BlogService;
use App\Services\SiteConfigurationService;
use App\Traits\WithGateProps;
use App\Traits\WithImagePicker;
use Illuminate\Support\Arr;
use Livewire\Component;

/**
 * Parish settings: identity, liturgy sources and the pastoral notes the public
 * pages show. Bank accounts are kept under Finance › Bank accounts, one per
 * purpose if the parish wants, rather than as one account here. Everything starts as SiteConfigurationService::initials() has it,
 * and every public page shows an honest empty state - or hides the dependent
 * action, as bank transfer does - until it is filled in here.
 *
 * The address, phone, email and social links are deliberately not here. They
 * are the site's own contact keys, edited from Site info, Contact locations and
 * Social handles; a second copy under "parish" was a second answer to the same
 * question, and the two drifted the moment one was saved without the other.
 */
new class extends Component
{
    use WithGateProps, WithImagePicker;

    /** @var array<string, mixed> */
    public array $parish = [];

    /**
     * The long notes, written in the rich-text editor and sanitised on save the
     * way a post body is, so the public pages can print them as HTML.
     */
    private const RICH_KEYS = ['mission', 'office_services', 'catechist_note', 'sick_call'];

    public function mount(): void
    {
        kSetSiteTitle('config', 'parish-settings');
        $this->setPageGate('config.parish-settings');

        $service = app(SiteConfigurationService::class);

        // initials() is the one list of keys. Laid under what is stored, so a key
        // added there after the file was first saved still gets a field.
        $this->parish = $service->group('parish');

        // The homepage photo lives in site-images.hero, as a path on the public
        // disk. Find the library image it came from so the slot shows it ticked.
        $heroPath = $service->getConfigs('site-images.hero', raw: true);

        if ($heroPath && $image = Image::query()->where('file_path', $heroPath)->first()) {
            $this->setImages('hero', [$image->id]);
        }
    }

    protected function imageSlots(): array
    {
        return ['hero' => ['multiple' => false]];
    }

    protected function rules(): array
    {
        return [
            'parish.tagline' => ['nullable', 'string', 'max:190'],
            'parish.archdiocese' => ['nullable', 'string', 'max:190'],
            'parish.welcome' => ['nullable', 'string', 'max:500'],
            'parish.about_intro' => ['nullable', 'string', 'max:500'],
            'parish.mission' => ['nullable', 'string', 'max:10000'],
            'parish.directions' => ['nullable', 'string', 'max:255'],
            'parish.accessibility_contact' => ['nullable', 'string', 'max:190'],
            'parish.catechist_contact' => ['nullable', 'string', 'max:500'],
            'parish.catechist_note' => ['nullable', 'string', 'max:10000'],
            'parish.office_services' => ['nullable', 'string', 'max:10000'],
            'parish.confession_schedule' => ['array', 'max:20'],
            'parish.confession_schedule.*.title' => ['required', 'string', 'max:60'],
            'parish.confession_schedule.*.day' => ['required', 'in:daily,0,1,2,3,4,5,6'],
            'parish.confession_schedule.*.note' => ['nullable', 'string', 'max:190'],
            'parish.sick_call' => ['nullable', 'string', 'max:10000'],
            'parish.livestreams' => ['array', 'max:10'],
            'parish.livestreams.*.label' => ['required', 'string', 'max:60'],
            'parish.livestreams.*.url' => ['required', 'url', 'starts_with:https://', 'max:255'],
            ...$this->imagePickerRules(),
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'parish.livestreams.*.label' => 'channel name',
            'parish.livestreams.*.url' => 'channel link',
            'parish.confession_schedule.*.title' => 'title',
            'parish.confession_schedule.*.day' => 'day',
            'parish.confession_schedule.*.note' => 'note',
        ];
    }

    public function addConfessionRow(): void
    {
        $this->parish['confession_schedule'][] = ['title' => 'Confession', 'day' => 'daily', 'note' => ''];
    }

    public function removeConfessionRow(int $index): void
    {
        unset($this->parish['confession_schedule'][$index]);
        $this->parish['confession_schedule'] = array_values($this->parish['confession_schedule']);
    }

    public function addLivestream(): void
    {
        $this->parish['livestreams'][] = ['label' => '', 'url' => ''];
    }

    public function removeLivestream(int $index): void
    {
        unset($this->parish['livestreams'][$index]);
        $this->parish['livestreams'] = array_values($this->parish['livestreams']);
    }

    public function save(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate();

        // Retired keys: the free-text confession box (now confession_schedule),
        // the single livestream link (now livestreams) and the per-topic
        // external liturgy links, which are no longer offered.
        unset($this->parish['confession_times'], $this->parish['livestream_url'], $this->parish['liturgy']);
        $this->parish['confession_schedule'] = array_values($this->parish['confession_schedule'] ?? []);
        $this->parish['livestreams'] = array_values($this->parish['livestreams'] ?? []);

        $blog = app(BlogService::class);

        foreach (self::RICH_KEYS as $key) {
            $this->parish[$key] = filled($this->parish[$key] ?? null) ? $blog->sanitize($this->parish[$key]) : '';
        }

        $service = app(SiteConfigurationService::class);
        $config = (array) ($service->getConfigs(raw: true) ?: []);
        $before = (array) ($config['parish'] ?? []);

        $config['parish'] = $this->parish;

        // No usage row backs this, because the configuration is not a model the
        // usage table can point at. The library's delete guard therefore does not
        // protect the hero; a deleted image falls back to the default artwork.
        data_set($config, 'site-images.hero', $this->slotImage('hero')?->file_path ?? '');

        $service->update($config);

        $changed = collect(Arr::dot($this->parish))
            ->filter(fn ($value, $key) => data_get($before, $key) !== $value)
            ->keys()->all();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::CONFIG_UPDATE, ' parish settings: '.(implode(', ', $changed) ?: 'no change'));

        return $this->respondSuccess(__('Parish settings saved.'));
    }
};
?>

<div>
    <form wire:submit="save" class="space-y-6">
        <flux:callout icon="information-circle">
            <flux:callout.text>
                {{ __('Only enter details the parish has confirmed. Anything left empty is simply not shown.') }}
                {{ __('The address, phone and email are edited in') }}
                <flux:link :href="route('admin.config.site')">{{ __('Site info') }}</flux:link>,
                {{ __('offices and branches in') }}
                <flux:link :href="route('admin.config.contact-locations')">{{ __('Contact locations') }}</flux:link>,
                {{ __('and social links in') }}
                <flux:link :href="route('admin.config.social-handles')">{{ __('Social handles') }}</flux:link>.
            </flux:callout.text>
        </flux:callout>

        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Identity & welcome') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="parish.tagline" :label="__('Tagline under the name')" :placeholder="__('e.g. A family of faith in the heart of the city')" />
                <flux:input wire:model="parish.archdiocese" :label="__('Archdiocese / deanery')" :placeholder="__('e.g. Archdiocese of Lagos, Ikeja Deanery')" />
            </div>
            <flux:textarea wire:model="parish.welcome" :label="__('Homepage welcome')" :placeholder="__('A short greeting shown on the homepage')" rows="2" />
            <flux:textarea wire:model="parish.about_intro" :label="__('About introduction')" :placeholder="__('A sentence or two introducing the parish')" rows="2" />
            <x-form.rich-text wire:model="parish.mission" :label="__('Mission (verified)')" :placeholder="__('The parish mission statement, as approved')" />
        </flux:card>

        <x-form.image-slot name="hero" :label="__('Homepage photo')" :description="__('An approved parish photo from the image library.')" :images="$this->slotImages('hero')" />

        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Finding us & contacts') }}</flux:heading>
            <flux:input wire:model="parish.directions" :label="__('Directions')" :placeholder="__('e.g. Opposite the main market, beside the primary school')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="parish.accessibility_contact" :label="__('Accessibility contact')" :placeholder="__('Name and phone of the contact person')" />
                <flux:textarea wire:model="parish.catechist_contact" :label="__('Catechist office contact')" :placeholder="__('Name, phone and office hours')" rows="2" />
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Liturgy & pastoral notes') }}</flux:heading>
            <div class="space-y-3">
                <div>
                    <flux:heading>{{ __('Confession & adoration times') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('One row per standing time. The homepage shows today\'s rows; Mass times shows them all.') }}</flux:text>
                </div>
                @foreach ($parish['confession_schedule'] ?? [] as $index => $row)
                    <div wire:key="confession-row-{{ $index }}" class="grid items-end gap-3 sm:grid-cols-[10rem_10rem_1fr_auto]">
                        <flux:input wire:model="parish.confession_schedule.{{ $index }}.title" :label="__('Title')" :placeholder="__('e.g. Confession or Adoration')" />
                        <flux:select wire:model="parish.confession_schedule.{{ $index }}.day" :label="__('Day')">
                            <flux:select.option value="daily">{{ __('Every day') }}</flux:select.option>
                            @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)<flux:select.option :value="(string) $weekday">{{ kWeekdayName($weekday) }}</flux:select.option>@endforeach
                        </flux:select>
                        <flux:input wire:model="parish.confession_schedule.{{ $index }}.note" :label="__('When & where')" :placeholder="__('e.g. After the morning Mass, at the sacristy')" />
                        <flux:button wire:click="removeConfessionRow({{ $index }})" variant="ghost" icon="trash" :aria-label="__('Remove row')" />
                    </div>
                @endforeach
                <flux:button wire:click="addConfessionRow" size="sm" icon="plus">{{ __('Add a time') }}</flux:button>
            </div>
            <x-form.rich-text wire:model="parish.sick_call" :label="__('Sick-call instructions (verified only)')" :placeholder="__('Who to call and what to have ready')" />
            <x-form.rich-text wire:model="parish.catechist_note" :label="__('Mass intention requirements')" :placeholder="__('e.g. Submit intentions at least a week before the Mass')" />
            <x-form.rich-text wire:model="parish.office_services" :label="__('Parish office services & requirements')" :placeholder="__('Services the office handles and what to bring for each')" />
            <div class="space-y-3">
                <div>
                    <flux:heading>{{ __('Livestream channels') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Each channel becomes a button on the Videos page.') }}</flux:text>
                </div>
                @foreach ($parish['livestreams'] ?? [] as $index => $stream)
                    <div wire:key="livestream-row-{{ $index }}" class="grid items-end gap-3 sm:grid-cols-[14rem_1fr_auto]">
                        <flux:input wire:model="parish.livestreams.{{ $index }}.label" :label="__('Channel name')" :placeholder="__('e.g. YouTube')" />
                        <flux:input wire:model="parish.livestreams.{{ $index }}.url" :label="__('Link')" placeholder="https://" />
                        <flux:button wire:click="removeLivestream({{ $index }})" variant="ghost" icon="trash" :aria-label="__('Remove channel')" />
                    </div>
                @endforeach
                <flux:button wire:click="addLivestream" size="sm" icon="plus">{{ __('Add a channel') }}</flux:button>
            </div>
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit" variant="primary">{{ __('Save settings') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    {{-- Outside the form: the library's own buttons would otherwise submit it. --}}
    <livewire:livewire.library.image-picker />
</div>
