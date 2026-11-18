<?php

namespace App\Models;

use App\Enums\SocietyGroupEnum;
use App\Enums\StatusDefault;
use App\Services\OutstationService;
use App\Services\SiteConfigurationService;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A church or chapel the parish serves away from its own. Its Masses are mass
 * rules and occurrences that point here; a rule pointing nowhere is the parish
 * church's.
 */
#[Unguarded]
class Outstation extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'flow_order' => 'integer',
            'status' => StatusDefault::class,
        ];
    }

    /**
     * Every save - the edit page, a publish switch, anything - carries the name
     * and status across to the outstation's community row.
     */
    protected static function booted(): void
    {
        static::saved(fn (Outstation $outstation) => app(OutstationService::class)->syncSociety($outstation));
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    // Getters

    public function label(): string
    {
        return $this->name;
    }

    /**
     * The map to embed, from whatever was pasted: an embed link or the whole
     * iframe Google hands out.
     */
    public function mapUrl(): ?string
    {
        return app(SiteConfigurationService::class)->mapEmbedUrl($this->map_embed);
    }

    // Relationships

    public function massRules(): HasMany
    {
        return $this->hasMany(MassRule::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(MassOccurrence::class);
    }

    /**
     * Its own community row: catechist, executive, roll, notices, accounts.
     */
    public function community(): HasOne
    {
        return $this->hasOne(Society::class)->where('society_group', SocietyGroupEnum::OUTSTATION);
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
        $query->orderBy('flow_order')->orderBy('name');
    }
}
