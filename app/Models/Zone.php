<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A parish zone. Who lives in it is on the person (users.zone_id); its
 * executive, roll, notices, accounts and public page are on its linked society,
 * which ZoneService keeps in step with it.
 */
#[Unguarded]
class Zone extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    /**
     * For staff: the name and the number together, "St. Peter's · Zone 3",
     * or just the number while the zone has no name.
     */
    public function label(): string
    {
        return filled($this->display_name) ? "{$this->display_name} · {$this->name}" : $this->name;
    }

    /**
     * For the public site: the name the parish knows the zone by, else its number.
     */
    public function publicName(): string
    {
        return filled($this->display_name) ? $this->display_name : $this->name;
    }

    // Relationships

    /**
     * The parishioners who live in this zone. The zone is on the person, not on
     * a society membership, so somebody in three societies is counted once.
     */
    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function society(): HasOne
    {
        return $this->hasOne(Society::class);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    /**
     * In the parish's own order - Zone 2 before Zone 10.
     */
    #[Scope]
    protected function inFlowOrder(Builder $query): void
    {
        $query->orderBy('flow_order')->orderBy('name');
    }
}
