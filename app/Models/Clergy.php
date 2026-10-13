<?php

namespace App\Models;

use App\Enums\ClergyGroupEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A priest or ordinary, current or historical.
 */
#[Unguarded]
class Clergy extends Model
{
    use WithDynamicModelFormatting;

    protected $table = 'clergy';

    protected function casts(): array
    {
        return [
            'clergy_group' => ClergyGroupEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function displayName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->full_name);
    }

    public function tenure(): ?string
    {
        if (! $this->tenure_start && ! $this->tenure_end) {
            return null;
        }

        return trim(($this->tenure_start ?? '?').' - '.($this->tenure_end ?? ($this->clergy_group->isCurrent() ? 'present' : '?')));
    }

    public function label(): string
    {
        return $this->displayName();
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
        $query->orderBy('flow_order')->orderBy('id');
    }
}
