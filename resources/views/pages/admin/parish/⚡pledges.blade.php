<?php

use App\Traits\WithGateProps;
use Livewire\Component;

/**
 * Pledges made to the parish itself rather than to a project or a harvest -
 * the pledges of a thanksgiving or a launching for the parish's general work.
 * A project's and a harvest's pledges are kept on their own screens.
 */
new class extends Component
{
    use WithGateProps;

    public function mount(): void
    {
        kSetSiteTitle('finance', 'pledges');
        $this->setPageGate('finance.pledges');
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <flux:heading size="lg" class="font-heading font-bold">{{ __('Pledges to the parish') }}</flux:heading>
        <flux:text>{{ __('Pledges towards a project or a harvest are kept on that project or harvest.') }}</flux:text>
        <livewire:livewire.pledges />
    </flux:card>
</div>
