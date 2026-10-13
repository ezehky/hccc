<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ProjectStageEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A parish project and its optional, verified-only progress.
 */
#[Unguarded]
class Project extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'project_stage' => ProjectStageEnum::class,
            'target_amount' => MoneyCast::class,
            'accepts_donations' => 'boolean',
            'show_progress' => 'boolean',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    /**
     * Open for giving. A planned project is announced, not collected for, and a
     * completed one stops unless somebody deliberately leaves it open.
     */
    public function isCollecting(): bool
    {
        return $this->status->isActive() && $this->accepts_donations && ! $this->project_stage->isPlanned();
    }

    public function label(): string
    {
        return $this->title;
    }

    // Relationships

    public function allocations(): MorphMany
    {
        return $this->morphMany(PaymentAllocation::class, 'allocatable');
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
