<?php

namespace App\Models;

use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Enums\LiturgySourceEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One day of the liturgical year as the parish has entered it: its title, rank
 * and colour, the reading citations, and the saint, if any.
 */
#[Unguarded]
class LiturgicalDay extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'liturgical_date' => 'date',
            'day_rank' => LiturgicalRankEnum::class,
            'liturgical_colour' => LiturgicalColourEnum::class,
            'content_source' => LiturgySourceEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->liturgical_date->format('j M Y').' - '.$this->title;
    }

    /**
     * The readings that have a citation, in the order they are proclaimed.
     *
     * The Gospel acclamation is in the order too, unless $acclamation is false -
     * a list of citations has no use for it. In Lent it is no Alleluia, and is
     * named for what it is.
     *
     * @return array<string, array{citation: string, text: ?string}>
     */
    public function readings(bool $acclamation = true): array
    {
        $acclamationLabel = filled($this->alleluia_text) && ! str_contains(strtolower(strip_tags($this->alleluia_text)), 'alleluia')
            ? 'Verse before the Gospel'
            : 'Alleluia';

        return collect([
            'First Reading' => ['first_reading', 'first_reading_text'],
            'Responsorial Psalm' => ['psalm', 'psalm_text'],
            'Second Reading' => ['second_reading', 'second_reading_text'],
            $acclamationLabel => ['alleluia', 'alleluia_text'],
            'Gospel' => ['gospel', 'gospel_text'],
        ])
            ->when(! $acclamation, fn ($readings) => $readings->except($acclamationLabel))
            ->filter(fn ($columns) => filled($this->{$columns[0]}))
            ->map(fn ($columns) => ['citation' => $this->{$columns[0]}, 'text' => $this->{$columns[1]}])
            ->all();
    }

    public function hasSaint(): bool
    {
        return filled($this->saint_name);
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function onDate(Builder $query, string $date): void
    {
        $query->whereDate('liturgical_date', $date);
    }

    #[Scope]
    protected function between(Builder $query, string $from, string $until): void
    {
        $query->whereDate('liturgical_date', '>=', $from)->whereDate('liturgical_date', '<=', $until)->orderBy('liturgical_date');
    }
}
