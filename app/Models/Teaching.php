<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Enums\TeachingCategoryEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One lesson of "Learn the faith" - a catechism answer, a sacrament
 * explained, a chapter of Church history.
 */
#[Unguarded]
class Teaching extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'teaching_category' => TeachingCategoryEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->title;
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
