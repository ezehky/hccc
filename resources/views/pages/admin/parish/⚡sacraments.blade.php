<?php

use App\Enums\SacramentEnum;
use App\Models\Sacrament;
use App\Traits\WithGateProps;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The seven sacrament pages. Each row exists from install, empty and
 * unpublished: the parish office writes the requirements, and a page goes live
 * only when somebody publishes it. Editing is on its own page, see
 * pages::admin.parish.sacrament-edit.
 */
new class extends Component
{
    use WithGateProps;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'sacraments');
        $this->setPageGate('parish.sacraments');
    }

    #[Computed]
    public function pages(): Collection
    {
        return Sacrament::query()->get()->sortBy(fn (Sacrament $page) => array_search($page->sacrament, SacramentEnum::cases(), true))->values();
    }
};
?>

<div class="space-y-6">
    <flux:card>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Sacrament') }}</flux:table.column>
                <flux:table.column>{{ __('Requirements') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->pages as $page)
                    <flux:table.row wire:key="sacrament-{{ $page->id }}">
                        <flux:table.cell class="font-medium">{{ $page->label() }}</flux:table.cell>
                        <flux:table.cell>{{ $page->requirements ? __('Written') : __('Not yet supplied') }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$page->status" /></flux:table.cell>
                        <flux:table.cell class="text-right"><x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" icon="pencil-square" :href="route('admin.parish.sacraments.edit', $page->sacrament->value)" wire:navigate>{{ __('Edit') }}</x-dashboard.gate.button></flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>
