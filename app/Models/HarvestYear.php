<?php

namespace App\Models;

use App\Enums\HarvestStageEnum;
use App\Enums\StatusDefault;
use App\Enums\StatusYes;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One annual harvest and bazaar programme.
 */
#[Unguarded]
class HarvestYear extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'harvest_stage' => HarvestStageEnum::class,
            'is_current' => StatusYes::class,
            'show_progress' => 'boolean',
            'allow_late_settlement' => 'boolean',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    /**
     * Whether a levy or contribution may be paid against this year right now.
     */
    public function acceptsPayments(): bool
    {
        return $this->status->isActive()
            && ($this->harvest_stage->acceptsPayments() || $this->allow_late_settlement);
    }

    public function label(): string
    {
        return "Harvest {$this->year}";
    }

    public function getRouteKeyName(): string
    {
        return 'year';
    }

    // Relationships

    /**
     * The accounts its members are told to transfer into.
     */
    public function bankAccounts(): MorphMany
    {
        return $this->morphMany(BankAccount::class, 'owner');
    }

    public function committee(): HasMany
    {
        return $this->hasMany(HarvestCommitteeMember::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(HarvestActivity::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(LevyAssessment::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function gallery(): BelongsTo
    {
        return $this->belongsTo(ImageFolder::class, 'image_folder_id');
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function current(Builder $query): void
    {
        $query->where('is_current', StatusYes::YES);
    }
}
