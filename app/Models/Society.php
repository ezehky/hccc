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
 * keeps its executive, roll, notices and accounts on (zone_id set), or the one
 * an outstation keeps them on (filed under OUTSTATION). Lists of societies use
 * societiesOnly(), of zones zonesOnly(), of outstation communities
 * outstationsOnly().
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

    /**
     * The outstation's own community row - not a society that merely meets
     * at an outstation, which keeps its ordinary group.
     */
    public function isOutstation(): bool
    {
        return $this->society_group === SocietyGroupEnum::OUTSTATION;
    }

    /**
     * Which of the three a row is - "zone", "outstation" or "society" - for
     * the screens that keep each kind apart.
     */
    public function kind(): string
    {
        return match (true) {
            $this->isZone() => 'zone',
            $this->isOutstation() => 'outstation',
            default => 'society',
        };
    }

    /**
     * The admin gate over this row's roll and executive. An outstation's sits
     * with the outstation itself.
     */
    public function parishGate(): string
    {
        return match ($this->kind()) {
            'zone' => 'societies.zones',
            'outstation' => 'parish.outstations',
            default => 'societies.societies-list',
        };
    }

    /**
     * Where the public reads about it.
     */
    public function publicUrl(): ?string
    {
        return match ($this->kind()) {
            'zone' => route('zones.show', $this->slug),
            'outstation' => $this->outstation ? route('outstations.show', $this->outstation) : null,
            default => route('societies.show', $this->slug),
        };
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

    /**
     * The outstation this is the community of, or the one this society meets
     * at. Null for the parish's own.
     */
    public function outstation(): BelongsTo
    {
        return $this->belongsTo(Outstation::class);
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

    /**
     * Societies proper: not a zone's row, not an outstation's community. A
     * society that meets at an outstation is still a society and is included.
     */
    #[Scope]
    protected function societiesOnly(Builder $query): void
    {
        $query->whereNull('zone_id')->where('society_group', '!=', SocietyGroupEnum::OUTSTATION);
    }

    #[Scope]
    protected function outstationsOnly(Builder $query): void
    {
        $query->where('society_group', SocietyGroupEnum::OUTSTATION);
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
