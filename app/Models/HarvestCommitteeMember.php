<?php

namespace App\Models;

use App\Enums\HarvestCommitteeRoleEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A seat on one year's harvest committee. The name shown publicly is the
 * person's own, read from their account.
 */
#[Unguarded]
class HarvestCommitteeMember extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'committee_role' => HarvestCommitteeRoleEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Relationships

    public function harvestYear(): BelongsTo
    {
        return $this->belongsTo(HarvestYear::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function inFlowOrder(Builder $query): void
    {
        // Seats in their order - chairman first - then by when they were added.
        $query->orderByRaw('case committee_role '.collect(HarvestCommitteeRoleEnum::cases())->map(fn ($role, $i) => "when '{$role->value}' then {$i}")->implode(' ').' else 99 end')
            ->orderBy('flow_order')
            ->orderBy('id');
    }
}
