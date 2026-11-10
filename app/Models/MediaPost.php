<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One occasion the media team has written up - a Sunday Mass, a Throne Room
 * night, a retreat - with its photos from the image library and its YouTube
 * videos from the video library.
 *
 * The photos and videos are not columns: they are usage rows in the "photos"
 * and "videos" fields, which is also what stops the libraries deleting
 * anything a post still shows. Being picked into a published post is what
 * puts a photo or a video on the public site, whatever its library
 * visibility says.
 */
#[Unguarded]
class MediaPost extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->title;
    }

    // Relationships

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The usage rows behind the photos - counted on the admin list. The photos
     * themselves are read in their picked order by ParishContentService.
     */
    public function photoUsages(): MorphMany
    {
        return $this->morphMany(ImageUsage::class, 'usable')->where('field', 'photos');
    }

    public function videoUsages(): MorphMany
    {
        return $this->morphMany(VideoUsage::class, 'usable')->where('field', 'videos');
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    /**
     * Newest occasion first; two on the same day in the order they were added.
     */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->orderByDesc('held_on')->orderByDesc('id');
    }
}
