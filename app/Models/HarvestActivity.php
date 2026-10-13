<?php

namespace App\Models;

use App\Enums\HarvestStageEnum;
use App\Enums\StatusActivity;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dated (or not yet dated) step in a harvest programme. Order and date are
 * separate, so committee milestones can precede the Sundays.
 */
#[Unguarded]
class HarvestActivity extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'activity_date' => 'date',
            'harvest_stage' => HarvestStageEnum::class,
            'activity_status' => StatusActivity::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->title;
    }

    // Relationships

    public function harvestYear(): BelongsTo
    {
        return $this->belongsTo(HarvestYear::class);
    }

    public function society(): BelongsTo
    {
        return $this->belongsTo(Society::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function gallery(): BelongsTo
    {
        return $this->belongsTo(ImageFolder::class, 'image_folder_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    // Scopes

    #[Scope]
    protected function inProgrammeOrder(Builder $query): void
    {
        $query->orderBy('flow_order')->orderBy('activity_date')->orderBy('id');
    }
}
