<?php

namespace App\Models;

use App\Enums\SocietyGroupEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A parish society, confraternity or apostolate - or the society row a zone
 * keeps its executive, roll, notices and accounts on (zone_id set). Lists of
 * societies use societiesOnly(), lists of zones zonesOnly().
 */
#[Unguarded]
class Society extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'society_group' => SocietyGroupEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->name;
    }

    public function isZone(): bool
    {
        return $this->zone_id !== null;
    }

    public function initials(): string
    {
        return str($this->name)->explode(' ')->map(fn ($w) => mb_substr($w, 0, 1))->take(3)->implode('');
    }

    // Relationships

    /**
     * The accounts its members are told to transfer into.
     */
    public function bankAccounts(): MorphMany
    {
        return $this->morphMany(BankAccount::class, 'owner');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function officers(): HasMany
    {
        return $this->hasMany(SocietyOfficer::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(SocietyMember::class);
    }

    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ParishEvent::class);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function societiesOnly(Builder $query): void
    {
        $query->whereNull('zone_id');
    }

    #[Scope]
    protected function zonesOnly(Builder $query): void
    {
        $query->whereNotNull('zone_id');
    }

    #[Scope]
    protected function inFlowOrder(Builder $query): void
    {
        $query->orderBy('flow_order')->orderBy('id');
    }
}
