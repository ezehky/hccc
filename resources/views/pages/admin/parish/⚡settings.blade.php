<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Services\ActivityLogService;
use App\Services\SiteConfigurationService;
use App\Traits\WithGateProps;
use Livewire\Component;

/**
 * Parish settings: identity, contacts, bank details for transfers, liturgy
 * sources and public notes. Everything starts empty, and every public page
 * shows an honest empty state - or hides the dependent action, as bank
 * transfer does - until it is filled in here.
 */
new class extends Component
{
    use WithGateProps;

    /** @var array<string, mixed> */
    public array $parish = [];

    public function mount(): void
    {
        kSetSiteTitle('config', 'parish-settings');
        $this->setPageGate('config.parish-settings');

        $stored = (array) (app(SiteConfigurationService::class)->getConfigs('parish', raw: false) ?: []);

        $this->parish = array_replace_recursive([
            'tagline' => '', 'welcome' => '', 'about_intro' => '', 'mission' => '', 'archdiocese' => '',
            'address' => '', 'directions' => '', 'phone' => '', 'email' => '', 'accessibility_contact' => '',
            'catechist_contact' => '', 'catechist_note' => '', 'office_services' => '', 'confession_times' => '',
            'sick_call' => '', 'livestream_url' => '', 'hero_image' => '',
            'bank' => ['bank_name' => '', 'account_name' => '', 'account_number' => ''],
            'socials' => ['facebook' => '', 'instagram' => '', 'youtube' => ''],
            'liturgy' => [
                'readings' => ['label' => '', 'url' => '', 'note' => ''],
                'saints' => ['label' => '', 'url' => '', 'note' => ''],
                'calendar' => ['label' => '', 'url' => '', 'note' => ''],
            ],
        ], $stored);
    }

    protected function rules(): array
    {
        return [
            'parish.email' => ['nullable', 'email'],
            'parish.livestream_url' => ['nullable', 'url', 'starts_with:https://'],
            'parish.socials.*' => ['nullable', 'url', 'starts_with:https://'],
            'parish.liturgy.*.url' => ['nullable', 'url', 'starts_with:https://'],
            'parish.bank.account_number' => ['nullable', 'regex:/^[0-9]{6,20}$/'],
            'parish.*' => ['nullable'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['parish.bank.account_number' => 'account number', 'parish.livestream_url' => 'livestream link'];
    }

    public function save(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate();

        $service = app(SiteConfigurationService::class);
        $config = (array) ($service->getConfigs(raw: true) ?: []);
        $before = (array) ($config['parish'] ?? []);

        $config['parish'] = $this->parish;
        $service->update($config);

        $changed = collect(\Illuminate\Support\Arr::dot($this->parish))
            ->filter(fn ($value, $key) => data_get($before, $key) !== $value)
            ->keys()->all();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::CONFIG_UPDATE, ' parish settings: '.(implode(', ', $changed) ?: 'no change'));

        return $this->respondSuccess(__('Parish settings saved.'));
    }
};
?>

<form wire:submit="save" class="space-y-6">
    <flux:callout icon="information-circle">{{ __('Only enter details the parish has confirmed. Anything left empty is simply not shown.') }}</flux:callout>

    <flux:card class="space-y-4">
        <flux:heading size="lg" class="font-heading font-bold">{{ __('Identity & welcome') }}</flux:heading>
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="parish.tagline" :label="__('Tagline under the name')" :placeholder="__('e.g. A family of faith in the heart of the city')" />
            <flux:input wire:model="parish.archdiocese" :label="__('Archdiocese / deanery')" :placeholder="__('e.g. Archdiocese of Lagos, Ikeja Deanery')" />
        </div>
        <flux:textarea wire:model="parish.welcome" :label="__('Homepage welcome')" :placeholder="__('A short greeting shown on the homepage')" rows="2" />
        <flux:textarea wire:model="parish.about_intro" :label="__('About introduction')" :placeholder="__('A sentence or two introducing the parish')" rows="2" />
        <flux:textarea wire:model="parish.mission" :label="__('Mission (verified)')" :placeholder="__('The parish mission statement, as approved')" rows="3" />
        <flux:input wire:model="parish.hero_image" :label="__('Homepage photo URL (approved parish photo from the image library)')" :placeholder="__('https://')" />
    </flux:card>

    <flux:card class="space-y-4">
        <flux:heading size="lg" class="font-heading font-bold">{{ __('Contacts') }}</flux:heading>
        <flux:textarea wire:model="parish.address" :label="__('Address')" :placeholder="__('Street, area, city, state')" rows="2" />
        <flux:input wire:model="parish.directions" :label="__('Directions')" :placeholder="__('e.g. Opposite the main market, beside the primary school')" />
        <div class="grid gap-4 sm:grid-cols-3">
            <flux:input wire:model="parish.phone" :label="__('Office phone')" :placeholder="__('e.g. +234 800 000 0000')" />
            <flux:input type="email" wire:model="parish.email" :label="__('Office email')" :placeholder="__('office@example.org')" />
            <flux:input wire:model="parish.accessibility_contact" :label="__('Accessibility contact')" :placeholder="__('Name and phone of the contact person')" />
        </div>
        <flux:textarea wire:model="parish.catechist_contact" :label="__('Catechist office contact')" :placeholder="__('Name, phone and office hours')" rows="2" />
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach (['facebook', 'instagram', 'youtube'] as $network)
                <flux:input wire:model="parish.socials.{{ $network }}" :label="ucfirst($network)" placeholder="https://" />
            @endforeach
        </div>
    </flux:card>

    <flux:card class="space-y-4">
        <flux:heading size="lg" class="font-heading font-bold">{{ __('Bank transfer') }}</flux:heading>
        <flux:text>{{ __('Bank transfer is offered on booking and giving pages only once a bank and account number are entered. Use the verified parish beneficiary account.') }}</flux:text>
        <div class="grid gap-4 sm:grid-cols-3">
            <flux:input wire:model="parish.bank.bank_name" :label="__('Bank')" :placeholder="__('e.g. First Bank')" />
            <flux:input wire:model="parish.bank.account_name" :label="__('Account name')" :placeholder="__('As it appears on the account')" />
            <flux:input wire:model="parish.bank.account_number" :label="__('Account number')" :placeholder="__('10-digit account number')" />
        </div>
    </flux:card>

    <flux:card class="space-y-4">
        <flux:heading size="lg" class="font-heading font-bold">{{ __('Liturgy & pastoral notes') }}</flux:heading>
        <flux:textarea wire:model="parish.confession_times" :label="__('Confession & adoration times')" :placeholder="__('e.g. Confessions: Saturdays 4–6pm. Adoration: Thursdays after evening Mass')" rows="2" />
        <flux:textarea wire:model="parish.sick_call" :label="__('Sick-call instructions (verified only)')" :placeholder="__('Who to call and what to have ready')" rows="2" />
        <flux:textarea wire:model="parish.catechist_note" :label="__('Mass intention requirements')" :placeholder="__('e.g. Submit intentions at least a week before the Mass')" rows="2" />
        <flux:textarea wire:model="parish.office_services" :label="__('Parish office services & requirements')" :placeholder="__('Services the office handles and what to bring for each')" rows="3" />
        <flux:input wire:model="parish.livestream_url" :label="__('Livestream channel link')" placeholder="https://" />
        @foreach (['readings' => __('Daily readings'), 'saints' => __('Saint of the day'), 'calendar' => __('Liturgical calendar')] as $topic => $label)
            <div class="grid gap-3 sm:grid-cols-3">
                <flux:input wire:model="parish.liturgy.{{ $topic }}.label" :label="$label.' — '.__('source name')" :placeholder="__('e.g. Vatican News')" />
                <flux:input wire:model="parish.liturgy.{{ $topic }}.url" :label="__('Approved link')" placeholder="https://" />
                <flux:input wire:model="parish.liturgy.{{ $topic }}.note" :label="__('Note')" :placeholder="__('Optional note shown beside the link')" />
            </div>
        @endforeach
    </flux:card>

    <div class="flex justify-end">
        <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit" variant="primary">{{ __('Save settings') }}</x-dashboard.gate.button>
    </div>
</form>
