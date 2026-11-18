<?php

namespace App\Models;

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A priest or ordinary, current or historical.
 *
 * Linked to the priest's own account where he has one, and then his name, form
 * of address and photograph are read from it. Only the clergy-specific facts -
 * position, tenure, biography - live here.
 */
#[Unguarded]
class Clergy extends Model
{
    use WithDynamicModelFormatting;

    protected $table = 'clergy';

    protected function casts(): array
    {
        return [
            'clergy_rank' => ClergyRankEnum::class,
            'clergy_group' => ClergyGroupEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    /**
     * "Rev. Fr. John Okafor". A title typed here wins over the one the account's
     * vocation suggests, so a Monsignor or a bishop is addressed as one.
     */
    public function displayName(): string
    {
        $title = $this->title ?: $this->user?->vocation->title();
        $name = $this->personName();

        // Names are often entered with the title already on them.
        if (! $title || str($name)->lower()->startsWith(str($title)->lower())) {
            return trim($name);
        }

        return trim($title.' '.$name);
    }

    public function personName(): string
    {
        return (string) ($this->user?->name ?? $this->full_name);
    }

    /**
     * The profile photograph, else the account's avatar, else nothing.
     */
    public function photoUrl(): ?string
    {
        if ($this->image) {
            return $this->imageUrl();
        }

        return $this->user?->avatar ? $this->user->avatarUrl() : null;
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

    // Relationships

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
        $query->orderBy('flow_order')->orderBy('id');
    }
}
