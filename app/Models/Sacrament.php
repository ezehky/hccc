<?php

namespace App\Models;

use App\Enums\SacramentEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The parish office's approved page for one sacrament.
 */
#[Unguarded]
class Sacrament extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'sacrament' => SacramentEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->sacrament->label();
    }

    public function getRouteKeyName(): string
    {
        return 'sacrament';
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }
}
