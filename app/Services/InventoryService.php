<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\InventoryConditionEnum;
use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Models\InventoryItem;
use App\Models\ParishEvent;
use App\Models\Project;
use App\Models\Society;
use App\Models\SocietyOfficer;
use App\Models\User;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * What societies, harvests, projects and fund-raising activities own, and who
 * keeps each list.
 *
 *  - a society's: its officers who keep its money - the president, the
 *    financial secretary, the treasurer - and its current secretary; every
 *    current officer may read it;
 *  - a harvest year's, or one of its activities': harvest staff;
 *  - a project's: whoever may edit projects;
 *  - an event's: whoever may edit events.
 */
#[Singleton]
class InventoryService
{
    public function canManage(User $user, Model $owner): bool
    {
        return match (true) {
            $owner instanceof Society => ($user->isAdmin() && kGate('societies.societies-list', GateAccessEnum::MODIFY, $user))
                || app(SocietyService::class)->leads($user, $owner)
                || SocietyOfficer::query()->current()->where('society_id', $owner->id)->where('user_id', $user->id)->get()
                    ->contains(fn (SocietyOfficer $office) => $office->officer_role->keepsAccounts()),
            $owner instanceof HarvestYear, $owner instanceof HarvestActivity => $user->isAdmin() && kGate('harvest', GateAccessEnum::MODIFY, $user),
            $owner instanceof Project => $user->isAdmin() && kGate('parish.projects', GateAccessEnum::MODIFY, $user),
            $owner instanceof ParishEvent => $user->isAdmin() && kGate('parish.events', GateAccessEnum::MODIFY, $user),
            default => false,
        };
    }

    public function canView(User $user, Model $owner): bool
    {
        if ($this->canManage($user, $owner)) {
            return true;
        }

        return match (true) {
            $owner instanceof Society => app(SocietyService::class)->isOfficer($user, $owner)
                || ($user->isAdmin() && kGate('societies.societies-list', GateAccessEnum::VIEW, $user)),
            $owner instanceof HarvestYear, $owner instanceof HarvestActivity => $user->isAdmin() && kGate('harvest', GateAccessEnum::VIEW, $user),
            $owner instanceof Project => $user->isAdmin() && kGate('parish.projects', GateAccessEnum::VIEW, $user),
            $owner instanceof ParishEvent => $user->isAdmin() && kGate('parish.events', GateAccessEnum::VIEW, $user),
            default => false,
        };
    }

    /**
     * @return Collection<int, InventoryItem>
     */
    public function itemsOf(Model $owner): Collection
    {
        return InventoryItem::query()->ownedBy($owner)->orderBy('name')->get();
    }

    /**
     * The value of what is still held, where it has been valued.
     */
    public function heldValue(Collection $items): float
    {
        return (float) $items
            ->filter(fn (InventoryItem $item) => $item->item_condition->isHeld())
            ->sum(fn (InventoryItem $item) => $item->totalValue() ?? 0);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE FORM

    /**
     * @return array<string, mixed>
     */
    public function formDefaults(): array
    {
        return [
            'name' => '', 'quantity' => 1, 'unit' => '', 'unit_value' => null,
            'item_condition' => InventoryConditionEnum::GOOD->value, 'location' => '', 'custodian' => '',
            'acquired_on' => null, 'note' => '',
        ];
    }

    public function formRules(string $prefix = 'item'): array
    {
        return [
            "{$prefix}.name" => ['required', 'string', 'max:190'],
            "{$prefix}.quantity" => ['required', 'numeric', 'min:0', 'max:9999999999'],
            "{$prefix}.unit" => ['nullable', 'string', 'max:30'],
            "{$prefix}.unit_value" => ['nullable', 'numeric', 'min:0'],
            "{$prefix}.item_condition" => ['required', Rule::enum(InventoryConditionEnum::class)],
            "{$prefix}.location" => ['nullable', 'string', 'max:190'],
            "{$prefix}.custodian" => ['nullable', 'string', 'max:190'],
            // Acquired already, or today - an inventory lists what is owned.
            "{$prefix}.acquired_on" => ['nullable', 'date', 'before_or_equal:today'],
            "{$prefix}.note" => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(Model $owner, array $data, User $by, ?InventoryItem $item = null): InventoryItem|string
    {
        if (! $this->canManage($by, $owner) || ($item && ! $this->owns($owner, $item))) {
            return 'You cannot change this inventory.';
        }

        $item ??= new InventoryItem(['added_by' => $by->id]);
        $item->owner()->associate($owner);
        $item->fill([
            'name' => trim($data['name']),
            'quantity' => (float) $data['quantity'],
            'unit' => ($data['unit'] ?? null) ?: null,
            'unit_value' => filled($data['unit_value'] ?? null) ? (float) $data['unit_value'] : null,
            'item_condition' => InventoryConditionEnum::from($data['item_condition']),
            'location' => ($data['location'] ?? null) ?: null,
            'custodian' => ($data['custodian'] ?? null) ?: null,
            'acquired_on' => ($data['acquired_on'] ?? null) ?: null,
            'note' => ($data['note'] ?? null) ?: null,
        ]);

        $activity = app(ActivityLogService::class);
        $creating = ! $item->exists;
        $affected = $creating ? null : $activity->affectedColumns($item);

        $item->save();

        $activity->logActivity(
            $creating ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE,
            " inventory of {$this->holderLabel($owner)}: {$item->name} ({$item->quantityLabel()})",
            $affected,
            model: $item,
        );

        return $item;
    }

    public function delete(Model $owner, InventoryItem $item, User $by): ?string
    {
        if (! $this->owns($owner, $item) || ! $this->canManage($by, $owner)) {
            return 'You cannot change this inventory.';
        }

        $label = "{$item->name} ({$item->quantityLabel()})";
        $item->delete();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::DELETE, " inventory of {$this->holderLabel($owner)}: {$label}");

        return null;
    }

    public function holderLabel(Model $owner): string
    {
        return match (true) {
            $owner instanceof HarvestYear => "harvest {$owner->year}",
            method_exists($owner, 'label') => (string) $owner->label(),
            default => class_basename($owner).' '.$owner->getKey(),
        };
    }

    protected function owns(Model $owner, InventoryItem $item): bool
    {
        return $item->owner_type === $owner->getMorphClass() && (int) $item->owner_id === (int) $owner->getKey();
    }
}
