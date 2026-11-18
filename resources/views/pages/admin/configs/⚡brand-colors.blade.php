<?php

use App\Enums\BrandPaletteEnum;
use App\Services\BrandColorService;
use App\Traits\WithGateProps;
use App\Traits\WithSiteConfigProcessor;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The install's two brand colours.
 *
 * One build serves every parish: BrandColorService turns what is saved here into
 * CSS variables the base layout prints over the compiled stylesheet, and the
 * emails read the same hexes through kBrandColor(). Nothing is rebuilt.
 */
new class extends Component
{
    use WithGateProps, WithSiteConfigProcessor;

    protected function configSubject(): string
    {
        return 'brand colours';
    }

    public function mount(): void
    {
        kSetSiteTitle('config', 'brand-colors');
        $this->setPageGate('config.brand-colors');
        $this->setConfigInitial();
    }

    protected function rules(): array
    {
        $rules = [
            'config.brand.palette' => ['required', Rule::enum(BrandPaletteEnum::class)],
        ];

        // A preset brings its own hexes, so the two fields are only asked for
        // while they are on screen.
        if ($this->palette()->isCustom()) {
            $rules['config.brand.primary'] = ['required', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'];
            $rules['config.brand.secondary'] = ['required', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'];
        }

        return $rules;
    }

    protected function messages(): array
    {
        return [
            'config.brand.primary.regex' => 'Enter a hex colour such as #d19526.',
            'config.brand.secondary.regex' => 'Enter a hex colour such as #13294a.',
        ];
    }

    /**
     * Picking a preset also copies its hexes into the custom fields, so switching
     * to Custom afterwards starts from the colours already on screen rather than
     * from whatever was typed last time.
     */
    public function pickPalette(string $value): void
    {
        $palette = BrandPaletteEnum::tryFrom($value);

        if (! $palette) {
            return;
        }

        $this->config['brand']['palette'] = $palette->value;

        if (! $palette->isCustom()) {
            $this->config['brand']['primary'] = $palette->primary();
            $this->config['brand']['secondary'] = $palette->secondary();
        }

        $this->resetValidation();
    }

    public function save(): bool
    {
        $this->checkGate();

        $this->validate();

        $service = app(BrandColorService::class);
        foreach (['primary', 'secondary'] as $role) {
            $this->config['brand'][$role] = $service->normalize(data_get($this->config, "brand.{$role}"))
                ?? BrandPaletteEnum::GOLD_NAVY->{$role}();
        }

        $this->saveConfig(true);

        // A full reload rather than wire:navigate: the colours are printed in
        // the <head>, which a navigate swap keeps.
        $this->redirectRoute('admin.config.brand-colors');

        return $this->respondSuccess('Brand colours saved.');
    }

    private function palette(): BrandPaletteEnum
    {
        return BrandPaletteEnum::tryFrom((string) data_get($this->config, 'brand.palette')) ?? BrandPaletteEnum::GOLD_NAVY;
    }

    /**
     * The two ramps as they would be saved, for the preview. A half-typed hex
     * previews as the colour it replaced rather than as nothing.
     */
    #[Computed]
    public function preview(): array
    {
        $service = app(BrandColorService::class);
        $palette = $this->palette();
        $fallback = BrandPaletteEnum::GOLD_NAVY;

        $primary = $palette->isCustom()
            ? ($service->normalize(data_get($this->config, 'brand.primary')) ?? $fallback->primary())
            : $palette->primary();
        $secondary = $palette->isCustom()
            ? ($service->normalize(data_get($this->config, 'brand.secondary')) ?? $fallback->secondary())
            : $palette->secondary();

        $foreground = $service->foreground($primary);

        return [
            'primary' => $service->scale($primary, BrandColorService::ANCHORS['primary']),
            'secondary' => $service->scale($secondary, BrandColorService::ANCHORS['secondary']),
            'foreground' => $foreground,
            'buttonContrast' => round($service->contrast($primary, $foreground), 1),
            'inkContrast' => round($service->contrast($secondary, '#ffffff'), 1),
        ];
    }
};
?>

<form wire:submit="save" class="space-y-6">
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <flux:card class="space-y-4 lg:col-span-2">
            <div>
                <flux:heading level="2" size="lg">Palette</flux:heading>
                <flux:text class="mt-1">The primary colours buttons and links; the secondary colours headings and the footer.</flux:text>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach (BrandPaletteEnum::cases() as $option)
                    @php($selected = data_get($config, 'brand.palette') === $option->value)

                    <button
                        type="button"
                        wire:key="palette-{{ $option->value }}"
                        wire:click="pickPalette('{{ $option->value }}')"
                        @class([
                            'flex items-center gap-3 rounded-xl border p-3 text-left transition',
                            'border-brand-500 ring-2 ring-brand-500/30' => $selected,
                            'border-slate-200 hover:border-slate-300 dark:border-white/10 dark:hover:border-white/20' => ! $selected,
                        ])
                    >
                        @if ($option->isCustom())
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 dark:bg-white/10">
                                <flux:icon name="eye-dropper" class="size-5 text-slate-500" />
                            </span>
                        @else
                            <span class="flex shrink-0 overflow-hidden rounded-lg ring-1 ring-inset ring-black/10">
                                <span class="size-10" style="background-color: {{ $option->primary() }}"></span>
                                <span class="size-10" style="background-color: {{ $option->secondary() }}"></span>
                            </span>
                        @endif

                        <span class="text-sm font-medium text-slate-800 dark:text-slate-100">{{ $option->label() }}</span>

                        @if ($selected)
                            <flux:icon name="check-circle" variant="solid" class="ms-auto size-5 text-brand-500" />
                        @endif
                    </button>
                @endforeach
            </div>

            @if (data_get($config, 'brand.palette') === BrandPaletteEnum::CUSTOM->value)
                <flux:separator variant="subtle" />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-form.color-field
                        wire:model.live.debounce.500ms="config.brand.primary"
                        label="Primary"
                        description="Buttons, links and highlights."
                    />

                    <x-form.color-field
                        wire:model.live.debounce.500ms="config.brand.secondary"
                        label="Secondary"
                        description="Headings, the footer and dark panels. Pick a deep shade."
                    />
                </div>
            @endif
        </flux:card>

        <flux:card class="space-y-5">
            <flux:heading level="2" size="lg">Preview</flux:heading>

            @foreach (['primary' => 'Primary', 'secondary' => 'Secondary'] as $role => $roleLabel)
                <div class="space-y-1.5">
                    <flux:text class="text-xs font-medium uppercase tracking-wide">{{ $roleLabel }}</flux:text>
                    <div class="flex overflow-hidden rounded-lg ring-1 ring-inset ring-black/10">
                        @foreach ($this->preview[$role] as $shade => $hex)
                            <span
                                wire:key="{{ $role }}-{{ $shade }}"
                                class="h-8 flex-1"
                                style="background-color: {{ $hex }}"
                                title="{{ $shade }} · {{ $hex }}"
                            ></span>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="space-y-3 rounded-xl p-4" style="background-color: {{ $this->preview['secondary'][900] }}">
                <p class="font-heading text-lg font-semibold text-white">Sunday Mass</p>
                <span
                    class="inline-flex rounded-full px-4 py-1.5 text-sm font-semibold"
                    style="background-color: {{ $this->preview['primary'][500] }}; color: {{ $this->preview['foreground'] }}"
                >
                    Book a Mass
                </span>
            </div>

            @if ($this->preview['inkContrast'] < 4.5)
                <flux:callout variant="warning" icon="exclamation-triangle" heading="The secondary is too light for white text." />
            @endif
        </flux:card>
    </div>

    <x-util.floating-actions>
        <x-dashboard.gate.button
            :gate="$pageGate"
            :level="$gateModify"
            type="submit"
            variant="primary"
            icon="check"
        >
            Save colours
        </x-dashboard.gate.button>
    </x-util.floating-actions>
</form>
