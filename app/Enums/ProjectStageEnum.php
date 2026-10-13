<?php

namespace App\Enums;

use App\Traits\WithEnumHelpers;

/**
 * The life of a parish project. Only an ongoing project takes donations by
 * default; a planned one is announced, not collected for.
 */
enum ProjectStageEnum: string
{
    use WithEnumHelpers;

    case PLANNED = 'planned';
    case ONGOING = 'ongoing';
    case COMPLETED = 'completed';

    public function isPlanned(): bool
    {
        return $this === self::PLANNED;
    }

    public function isOngoing(): bool
    {
        return $this === self::ONGOING;
    }

    public function isCompleted(): bool
    {
        return $this === self::COMPLETED;
    }

    public function color(): string
    {
        return match ($this) {
            self::PLANNED => 'zinc',
            self::ONGOING => 'green',
            self::COMPLETED => 'blue',
        };
    }
}
