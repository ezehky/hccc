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
    private const RICH_KEYS = ['mission', 'priest_message', 'office_services', 'catechist_note', 'sick_call'];

    public function mount(): void
    {
        kSetSiteTitle('config', 'parish-settings');
        $this->setPageGate('config.parish-settings');

        $service = app(SiteConfigurationService::class);

        // initials() is the one list of keys. Laid under what is stored, so a key
        // added there after the file was first saved still gets a field.
        $this->parish = $service->group('parish');

        // The homepage photos are public-disk paths, not image ids. Find the
        // library images they came from so each slot shows them ticked. A site
        // saved before the slider has only site-images.hero.
        $heroPaths = (array) ($this->parish['hero_slides'] ?? []) ?: array_filter([$service->getConfigs('site-images.hero', raw: true)]);

        $this->setImages('hero', $this->imageIdsFor($heroPaths));

        foreach (['today', 'readings'] as $card) {
            $this->setImages("card_{$card}", $this->imageIdsFor(array_filter([data_get($this->parish, "card_images.{$card}")])));
        }
    }

    protected function imageSlots(): array
    {
        return [
            'hero' => ['multiple' => true, 'max' => 6],
            'card_today' => ['multiple' => false],
            'card_readings' => ['multiple' => false],
        ];
    }

    /**
     * Library ids for stored paths, in the stored order.
     *
     * @param  array<int, string>  $paths
     * @return array<int, int>
     */
    private function imageIdsFor(array $paths): array
    {
        $ids = Image::query()->whereIn('file_path', $paths)->pluck('id', 'file_path');

        return collect($paths)->map(fn ($path) => $ids[$path] ?? null)->filter()->values()->all();
    }

    protected function rules(): array
    {
        return [
            'parish.tagline' => ['nullable', 'string', 'max:190'],
            'parish.archdiocese' => ['nullable', 'string', 'max:190'],
            'parish.welcome' => ['nullable', 'string', 'max:500'],
            'parish.motto' => ['nullable', 'string', 'max:120'],
            'parish.hero_quote' => ['nullable', 'string', 'max:300'],
            'parish.priest_message' => ['nullable', 'string', 'max:10000'],
            'parish.about_intro' => ['nullable', 'string', 'max:500'],
            'parish.mission' => ['nullable', 'string', 'max:10000'],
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
            'parish.find_me_enabled' => ['boolean'],
            'parish.find_me_list_all' => ['boolean'],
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
        unset($this->parish['confession_times'], $this->parish['livestream_url'], $this->parish['liturgy'], $this->parish['catechist_contact'], $this->parish['directions'], $this->parish['accessibility_contact']);
        $this->parish['confession_schedule'] = array_values($this->parish['confession_schedule'] ?? []);
        $this->parish['livestreams'] = array_values($this->parish['livestreams'] ?? []);
        $this->parish['find_me_enabled'] = (bool) ($this->parish['find_me_enabled'] ?? true);
        $this->parish['find_me_list_all'] = (bool) ($this->parish['find_me_list_all'] ?? false);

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
        $config['parish']['hero_slides'] = $this->slotImages('hero')->pluck('file_path')->all();
        $config['parish']['card_images'] = [
            'today' => $this->slotImage('card_today')?->file_path ?? '',
            'readings' => $this->slotImage('card_readings')?->file_path ?? '',
        ];
        data_set($config, 'site-images.hero', $config['parish']['hero_slides'][0] ?? '');

        $service->update($config);

        $changed = collect(Arr::dot($this->parish))
            ->filter(fn ($value, $key) => data_get($before, $key) !== $value)
            ->keys()->all();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::CONFIG_UPDATE, ' parish settings: '.(implode(', ', $changed) ?: 'no change'));

        return $this->respondSuccess(__('Parish settings saved.'));
    }
};
?>



{{-- Tabs are Alpine, not Flux: the tab component is Flux Pro. Every panel stays
     in the DOM, so a save sends every field whichever tab is open. A tab holding
     a validation error carries a dot, and the open tab is remembered per browser. --}}
<div
    x-data="{
        tab: (() => { try { return localStorage.getItem('parish-settings-tab') || 'identity' } catch { return 'identity' } })(),
        show(name) { this.tab = name; try { localStorage.setItem('parish-settings-tab', name) } catch {} },
    }"
>
    @php($tabs = [
        'identity' => ['label' => __('Identity'), 'icon' => 'building-library', 'fields' => ['parish.tagline', 'parish.archdiocese', 'parish.motto', 'parish.about_intro', 'parish.mission']],
        'homepage' => ['label' => __('Homepage'), 'icon' => 'home', 'fields' => ['parish.welcome', 'parish.hero_quote', 'parish.priest_message', 'image_slots']],
        'worship' => ['label' => __('Worship'), 'icon' => 'sparkles', 'fields' => ['parish.confession_schedule', 'parish.livestreams']],
        'offices' => ['label' => __('Offices & care'), 'icon' => 'briefcase', 'fields' => ['parish.office_services', 'parish.catechist_note', 'parish.sick_call']],
        'find-me' => ['label' => __('Find Me'), 'icon' => 'magnifying-glass', 'fields' => ['parish.find_me_enabled', 'parish.find_me_list_all']],
    ])

    <form wire:submit="save" class="space-y-6">
        <div role="tablist" aria-label="{{ __('Parish settings sections') }}" class="flex gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 dark:border-white/10 dark:bg-white/5">
            @foreach ($tabs as $key => $item)
                @php($hasError = collect($item['fields'])->contains(fn ($field) => collect($errors->keys())->contains(fn ($error) => str_starts_with($error, $field))))
                <button
                    type="button"
                    role="tab"
                    x-on:click="show('{{ $key }}')"
                    :aria-selected="tab === '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'bg-lime-500 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-900/5 dark:text-slate-300 dark:hover:bg-white/10'"
                    class="relative flex shrink-0 items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium whitespace-nowrap transition-colors"
                >
                    <flux:icon :name="$item['icon']" variant="micro" />
                    {{ $item['label'] }}
                    @if ($hasError)
                        <span class="size-2 rounded-full bg-red-500" aria-label="{{ __('Has errors') }}"></span>
                    @endif
                </button>
            @endforeach
        </div>

        {{-- Identity --}}
        <div x-show="tab === 'identity'" role="tabpanel" class="space-y-6">
            <flux:card class="space-y-4">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Name & motto') }}</flux:heading>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="parish.tagline" :label="__('Tagline under the name')" :placeholder="__('e.g. A family of faith in the heart of the city')" />
                    <flux:input wire:model="parish.archdiocese" :label="__('Archdiocese / deanery')" :placeholder="__('e.g. Archdiocese of Lagos, Ikeja Deanery')" />
                </div>
                <flux:input wire:model="parish.motto" :label="__('Motto')" :description="__('Under the name in the footer. Leave empty to hide it.')" :placeholder="__('e.g. Christ · Community · Service')" />
            </flux:card>

            <flux:card class="space-y-4">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('About the parish') }}</flux:heading>
                <flux:textarea wire:model="parish.about_intro" :label="__('About introduction')" :placeholder="__('A sentence or two introducing the parish')" rows="2" />
                <x-form.rich-text wire:model="parish.mission" :label="__('Mission (verified)')" :placeholder="__('The parish mission statement, as approved')" />
            </flux:card>
        </div>

        {{-- Homepage --}}
        <div x-show="tab === 'homepage'" x-cloak role="tabpanel" class="space-y-6">
            <flux:card class="space-y-4">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Homepage words') }}</flux:heading>
                <flux:textarea wire:model="parish.welcome" :label="__('Homepage welcome')" :placeholder="__('A short greeting shown on the homepage')" rows="2" />
                <flux:textarea wire:model="parish.hero_quote" :label="__('Homepage photo quote')" :description="__('Shown on the homepage photo when no Gospel is entered for the day. Leave empty to hide it.')" :placeholder="__('e.g. A short prayer or verse')" rows="2" />
                <x-form.rich-text wire:model="parish.priest_message" :label="__('Parish priest\'s welcome message')" :description="__('Shown on the homepage beside the parish priest\'s photo. Leave empty to hide it.')" :placeholder="__('A word of welcome from the parish priest')" />
            </flux:card>

            <x-form.image-slot name="hero" :label="__('Homepage photos')" :description="__('Up to six approved parish photos. They take turns in the order shown.')" :images="$this->slotImages('hero')" multiple :max="6" />

            <div class="grid gap-6 md:grid-cols-2">
                <x-form.image-slot name="card_today" :label="__('“Today at the Parish” card photo')" :description="__('Optional.')" :images="$this->slotImages('card_today')" />
                <x-form.image-slot name="card_readings" :label="__('“Today\'s Readings” card photo')" :description="__('Optional.')" :images="$this->slotImages('card_readings')" />
            </div>
        </div>

        {{-- Worship --}}
        <div x-show="tab === 'worship'" x-cloak role="tabpanel" class="space-y-6">
            <flux:card class="space-y-4">
                <div>
                    <flux:heading size="lg" class="font-heading font-bold">{{ __('Confession & adoration times') }}</flux:heading>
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
                <div><flux:button wire:click="addConfessionRow" size="sm" icon="plus">{{ __('Add a time') }}</flux:button></div>
            </flux:card>

            <flux:card class="space-y-4">
                <div>
                    <flux:heading size="lg" class="font-heading font-bold">{{ __('Livestream channels') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Each channel becomes a button on the Videos page.') }}</flux:text>
                </div>
                @foreach ($parish['livestreams'] ?? [] as $index => $stream)
                    <div wire:key="livestream-row-{{ $index }}" class="grid items-end gap-3 sm:grid-cols-[14rem_1fr_auto]">
                        <flux:input wire:model="parish.livestreams.{{ $index }}.label" :label="__('Channel name')" :placeholder="__('e.g. YouTube')" />
                        <flux:input wire:model="parish.livestreams.{{ $index }}.url" :label="__('Link')" placeholder="https://" />
                        <flux:button wire:click="removeLivestream({{ $index }})" variant="ghost" icon="trash" :aria-label="__('Remove channel')" />
                    </div>
                @endforeach
                <div><flux:button wire:click="addLivestream" size="sm" icon="plus">{{ __('Add a channel') }}</flux:button></div>
            </flux:card>
        </div>

        {{-- Offices & care --}}
        <div x-show="tab === 'offices'" x-cloak role="tabpanel" class="space-y-6">
            <flux:callout icon="information-circle">
                <flux:callout.text>
                    {{ __('Addresses, phones and maps are kept in') }}
                    <flux:link :href="route('admin.config.contact-locations')">{{ __('Contact locations') }}</flux:link>.
                    {{ __('The catechists shown on the site are the staff on the Catechist role, set in') }}
                    <flux:link :href="route('admin.roles')">{{ __('Roles') }}</flux:link>.
                </flux:callout.text>
            </flux:callout>

            <flux:card class="space-y-4">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Offices') }}</flux:heading>
                <x-form.rich-text wire:model="parish.office_services" :label="__('Parish office services & requirements')" :placeholder="__('Services the office handles and what to bring for each')" />
                <x-form.rich-text wire:model="parish.catechist_note" :label="__('Mass intention requirements')" :placeholder="__('e.g. Submit intentions at least a week before the Mass')" />
            </flux:card>

            <flux:card class="space-y-4">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Care of the sick') }}</flux:heading>
                <x-form.rich-text wire:model="parish.sick_call" :label="__('Sick-call instructions (verified only)')" :placeholder="__('Who to call and what to have ready')" />
            </flux:card>
        </div>

        {{-- Find Me --}}
        <div x-show="tab === 'find-me'" x-cloak role="tabpanel" class="space-y-6">
            <flux:card class="space-y-6">
                <div>
                    <flux:heading size="lg" class="font-heading font-bold">{{ __('Find a parishioner') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('The public page where parishioners who chose to be listed can be found. Each person still decides on their own profile whether they are listed and what is shown.') }}</flux:text>
                </div>
                <flux:switch wire:model.live="parish.find_me_enabled" :label="__('Open the Find a parishioner page')" :description="__('Off closes the page and removes it from the menu. The choices people made on their profiles are kept for when it reopens.')" />
                <flux:switch wire:model="parish.find_me_list_all" :label="__('Show everyone listed from the start')" :description="__('On, every listed parishioner is shown when the page opens and the society and zone filters work on their own. Off, nobody is shown until a name or member number is searched, which makes the list harder to copy.')" :disabled="! ($parish['find_me_enabled'] ?? true)" />
            </flux:card>
        </div>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit" variant="primary">{{ __('Save settings') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>

    {{-- Outside the form: the library's own buttons would otherwise submit it. --}}
    <livewire:livewire.library.image-picker />
</div>
