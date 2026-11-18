<?php

namespace App\Services;

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Enums\MediaVisibilityEnum;
use App\Enums\PrayerCategoryEnum;
use App\Enums\StatusActivity;
use App\Enums\StatusDefault;
use App\Enums\StatusUser;
use App\Enums\TeachingCategoryEnum;
use App\Enums\UserTypeEnum;
use App\Models\Clergy;
use App\Models\Image;
use App\Models\ImageFolder;
use App\Models\KnighthoodBann;
use App\Models\LiturgicalDay;
use App\Models\MarriageBann;
use App\Models\MediaPost;
use App\Models\Notice;
use App\Models\ParishEvent;
use App\Models\Post;
use App\Models\Prayer;
use App\Models\Project;
use App\Models\Society;
use App\Models\Teaching;
use App\Models\User;
use App\Models\Vacancy;
use App\Models\Video;
use App\Models\VideoUsage;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * The public read side of the parish: every list a public page shows, already
 * narrowed to what may be published.
 *
 * Kept in one place so the homepage, the section pages and search cannot
 * disagree about what "published" means - a submitted society notice that
 * leaked into search but not the listing would be exactly the kind of drift
 * this exists to prevent.
 */
#[Singleton]
class ParishContentService
{
    public function notices(?int $societyId = null): Builder
    {
        return Notice::query()
            ->published()
            ->when($societyId, fn ($query) => $query->where('society_id', $societyId))
            ->with('society')
            ->orderByDesc('is_pinned')
            ->orderByDesc('publish_at')
            ->orderByDesc('id');
    }

    public function upcomingEvents(): Builder
    {
        return ParishEvent::query()
            ->active()
            ->where(fn ($query) => $query
                ->where('starts_at', '>=', now()->startOfDay())
                ->orWhere('ends_at', '>=', now()))
            ->orderBy('starts_at');
    }

    public function pastEvents(): Builder
    {
        return ParishEvent::query()
            ->active()
            ->where('starts_at', '<', now()->startOfDay())
            ->orderByDesc('starts_at');
    }

    /**
     * @return Collection<int, Project>
     */
    public function projects(?string $stage = null): Collection
    {
        return Project::query()
            ->active()
            ->when($stage, fn ($query) => $query->where('project_stage', $stage))
            ->inFlowOrder()
            ->get();
    }

    /**
     * @return Collection<int, Society>
     */
    public function societies(): Collection
    {
        return Society::query()->societiesOnly()->active()->with('outstation:id,name,slug')->inFlowOrder()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Clergy>
     */
    /**
     * Published clergy of one rank, optionally only those serving now or only
     * those who served before, in the order the parish set.
     */
    public function clergy(?ClergyRankEnum $rank = null, ClergyGroupEnum ...$groups): Collection
    {
        return Clergy::query()
            ->active()
            ->with('user:id,name,vocation,avatar')
            ->when($rank, fn ($query) => $query->where('clergy_rank', $rank))
            ->when($groups, fn ($query) => $query->whereIn('clergy_group', $groups))
            ->inFlowOrder()
            ->get();
    }

    public function parishPriest(): ?Clergy
    {
        return $this->clergy(ClergyRankEnum::PRIEST, ClergyGroupEnum::CURRENT)->first();
    }

    /**
     * The staff on the Catechist role, for the public Catechist office page.
     * Read from the accounts rather than typed into settings, so the page
     * follows whoever the parish puts on the role. Name, photo and phone only.
     *
     * @return Collection<int, User>
     */
    public function catechists(): Collection
    {
        return User::query()
            ->where('user_type', UserTypeEnum::ADMIN)
            ->where('status', StatusUser::ACTIVE)
            ->whereHas('roles', fn ($query) => $query->where('slug', 'catechist')->where('status', StatusDefault::ACTIVE))
            ->orderBy('name')
            ->get(['id', 'name', 'avatar', 'phone_number', 'phone_dial_code']);
    }

    /**
     * @return Collection<int, MarriageBann>
     */
    public function banns(): Collection
    {
        return MarriageBann::query()->published()->orderBy('publish_from')->get();
    }

    /**
     * Knighthood candidates being published, beside the marriage banns.
     *
     * @return Collection<int, KnighthoodBann>
     */
    public function knighthoodBanns(): Collection
    {
        return KnighthoodBann::query()->published()->with('user:id,name', 'order:id,name')->orderBy('publish_from')->get();
    }

    /**
     * @return Collection<int, Vacancy>
     */
    public function openVacancies(): Collection
    {
        return Vacancy::query()->active()
            ->where(fn ($query) => $query->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()))
            ->orderBy('closes_on')
            ->get();
    }

    /**
     * The published prayer book, a list per section in the order the enum
     * declares the sections. See sectionedBook() for the filter.
     *
     * @return Collection<string, Collection<int, Prayer>>
     */
    public function prayerBook(?PrayerCategoryEnum $category = null, ?string $term = null): Collection
    {
        return $this->sectionedBook(
            Prayer::query()->active(), 'prayer_category', PrayerCategoryEnum::cases(), $category, $term,
            ['id', 'prayer_category', 'title', 'slug', 'summary', 'image', 'prayer_days'],
        );
    }

    /**
     * How many published prayers each section holds, for the filter chips.
     *
     * @return Collection<string, int>
     */
    public function prayerCounts(): Collection
    {
        return $this->sectionCounts(Prayer::query()->active(), 'prayer_category');
    }

    /**
     * The published teachings - catechism, the sacraments explained, Church
     * history and the rest - a list per section. See sectionedBook().
     *
     * @return Collection<string, Collection<int, Teaching>>
     */
    public function teachingBook(?TeachingCategoryEnum $category = null, ?string $term = null): Collection
    {
        return $this->sectionedBook(
            Teaching::query()->active(), 'teaching_category', TeachingCategoryEnum::cases(), $category, $term,
            ['id', 'teaching_category', 'title', 'slug', 'summary', 'image'],
        );
    }

    /**
     * @return Collection<string, int>
     */
    public function teachingCounts(): Collection
    {
        return $this->sectionCounts(Teaching::query()->active(), 'teaching_category');
    }

    /**
     * A sectioned, ordered library - the prayer book, the teachings - as a
     * list per section in the order the enum declares the sections. A section
     * with nothing published, or nothing matching the filter, is left out
     * rather than shown as an empty heading.
     *
     * The term is matched against the title, the summary and the text itself,
     * so "contrition" finds the prayer and "Lamb of God" finds the Mass part
     * it is said in. Under two characters it is no filter at all.
     *
     * @param  array<int, \BackedEnum>  $sections
     * @param  array<int, string>  $columns
     * @return Collection<string, Collection<int, Model>>
     */
    protected function sectionedBook(Builder $query, string $column, array $sections, ?\BackedEnum $category, ?string $term, array $columns): Collection
    {
        $term = trim((string) $term);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        $rows = $query
            ->when($category, fn ($query) => $query->where($column, $category))
            ->when(mb_strlen($term) >= 2, fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', $like)
                ->orWhere('summary', 'like', $like)
                ->orWhere('content', 'like', $like)))
            ->inFlowOrder()
            ->get($columns)
            ->groupBy(fn (Model $row) => $row->{$column}->value);

        return collect($sections)
            ->mapWithKeys(fn (\BackedEnum $section) => [$section->value => $rows->get($section->value, collect())])
            ->filter(fn (Collection $section) => $section->isNotEmpty());
    }

    /**
     * How many rows each section of a library holds, for its filter chips.
     * Sections with none are absent.
     *
     * @return Collection<string, int>
     */
    protected function sectionCounts(Builder $query, string $column): Collection
    {
        return $query
            ->selectRaw("{$column}, count(*) as total")
            ->groupBy($column)
            ->pluck('total', $column)
            ->map(fn ($total) => (int) $total);
    }

    /**
     * The Rosary mysteries for one weekday in the parish clock - Joyful on a
     * Monday, Sorrowful on a Tuesday - or null when none is published for it.
     */
    public function rosaryForDay(?int $weekday = null): ?Prayer
    {
        $weekday ??= kParishNow()->dayOfWeek;

        return Prayer::query()->active()
            ->where('prayer_category', PrayerCategoryEnum::ROSARY)
            ->whereNotNull('prayer_days')
            ->inFlowOrder()
            ->get()
            ->first(fn (Prayer $prayer) => $prayer->isForDay($weekday));
    }

    /**
     * System folders an administrator has made public - the parish albums. A
     * member's own folder, or a private one, never appears here.
     */
    public function albums(): Builder
    {
        return ImageFolder::query()
            ->whereNull('user_id')
            ->where('visibility', MediaVisibilityEnum::PUBLIC)
            ->where('status', StatusDefault::ACTIVE)
            ->orderBy('name');
    }

    /**
     * Only the public images of an album, whatever the folder says: visibility
     * belongs to the image, never inherited from where it is filed.
     */
    public function albumImages(ImageFolder $folder): HasMany
    {
        return $folder->images()
            ->where('visibility', MediaVisibilityEnum::PUBLIC)
            ->where('status', StatusDefault::ACTIVE)
            ->latest('id');
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // MEDIA POSTS - the Activities page

    /**
     * Published media posts, newest occasion first, optionally narrowed to one
     * subject or to the posts that carry a video.
     */
    public function mediaPosts(?string $subject = null, bool $withVideos = false): Builder
    {
        return MediaPost::query()
            ->active()
            ->when(filled($subject), fn ($query) => $query->where('subject', $subject))
            ->when($withVideos, fn ($query) => $query->whereIn('id', VideoUsage::query()
                ->where('usable_type', (new MediaPost)->getMorphClass())
                ->where('field', 'videos')
                ->select('usable_id')))
            ->newestFirst();
    }

    /**
     * Every subject used so far, for the public filter and the editor's
     * suggestions. Published only, unless the editor asks for all of them.
     *
     * @return Collection<int, string>
     */
    public function mediaSubjects(bool $publishedOnly = true): Collection
    {
        return MediaPost::query()
            ->when($publishedOnly, fn ($query) => $query->active())
            ->whereNotNull('subject')
            ->distinct()
            ->orderBy('subject')
            ->pluck('subject');
    }

    /**
     * The picture a post's card shows: the chosen cover, else the first photo,
     * else the first video's thumbnail. Null only for a post with nothing in it.
     */
    public function mediaPostCover(MediaPost $post): ?string
    {
        if ($post->image) {
            return $post->imageUrl();
        }

        return $this->mediaPostPhotos($post)->first()?->url()
            ?? $this->mediaPostVideos($post)->first()?->thumbnailUrl();
    }

    /**
     * A post's photos, in the order they were picked. Visibility is not
     * checked: picking a photo into a published post is what publishes it.
     *
     * @return Collection<int, Image>
     */
    public function mediaPostPhotos(MediaPost $post): Collection
    {
        $ids = app(ImageLibraryService::class)->usedImageIds($post, 'photos');

        return Image::query()->whereKey($ids)->active()->get()
            ->sortBy(fn (Image $image) => array_search($image->id, $ids, true))
            ->values();
    }

    /**
     * A post's videos, in the order they were picked. See mediaPostPhotos().
     *
     * @return Collection<int, Video>
     */
    public function mediaPostVideos(MediaPost $post): Collection
    {
        $ids = app(VideoLibraryService::class)->usedVideoIds($post, 'videos');

        return Video::query()->whereKey($ids)->active()->get()
            ->sortBy(fn (Video $video) => array_search($video->id, $ids, true))
            ->values();
    }

    public function isEventLive(ParishEvent $event): bool
    {
        return ! $event->event_status->isCancelled() && $event->status->isActive();
    }

    /**
     * Site search over published public content only. Never members, bookings,
     * intentions, payments, appointments or evidence - none of those tables are
     * even asked.
     *
     * @return array<string, Collection<int, array{title: string, url: string, excerpt: ?string}>>
     */
    public function search(string $term): array
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return array_filter([
            __('Announcements') => $this->notices()->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('body', 'like', $like))
                ->limit(8)->get()
                ->map(fn (Notice $notice) => ['title' => $notice->title, 'url' => route('notices.show', $notice->slug), 'excerpt' => $notice->excerpt]),
            __('Events') => ParishEvent::query()->active()->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('summary', 'like', $like))
                ->limit(8)->get()
                ->map(fn (ParishEvent $event) => ['title' => $event->title, 'url' => route('events.show', $event), 'excerpt' => $event->summary]),
            __('News & reflections') => app(BlogService::class)->publishedQuery(null, null, $term)->limit(8)->get()
                ->map(fn (Post $post) => ['title' => $post->title, 'url' => route('blog.show', $post), 'excerpt' => $post->excerpt ?? null]),
            __('Societies') => Society::query()->active()->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('summary', 'like', $like))
                ->limit(8)->get()
                ->map(fn (Society $society) => ['title' => $society->name, 'url' => $society->publicUrl(), 'excerpt' => $society->summary])
                ->filter(fn (array $hit) => $hit['url'] !== null)->values(),
            __('Prayers') => Prayer::query()->active()->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('summary', 'like', $like))
                ->limit(8)->get()
                ->map(fn (Prayer $prayer) => ['title' => $prayer->title, 'url' => route('prayers.show', $prayer), 'excerpt' => $prayer->summary]),
            __('Learn the faith') => Teaching::query()->active()->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('summary', 'like', $like))
                ->limit(8)->get()
                ->map(fn (Teaching $teaching) => ['title' => $teaching->title, 'url' => route('teachings.show', $teaching), 'excerpt' => $teaching->summary]),
            __('Activities') => $this->mediaPosts()->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('subject', 'like', $like))
                ->limit(8)->get()
                ->map(fn (MediaPost $post) => ['title' => $post->title, 'url' => route('activities.show', $post), 'excerpt' => $post->subject]),
            __('Projects') => Project::query()->active()->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('summary', 'like', $like))
                ->limit(8)->get()
                ->map(fn (Project $project) => ['title' => $project->title, 'url' => route('projects.show', $project), 'excerpt' => $project->summary]),
        ], fn (Collection $results) => $results->isNotEmpty());
    }

    /**
     * Events still going ahead that run on any day of the window, for the
     * calendar. Overlap, not start: a retreat that began last month and runs
     * into this one is on this month's calendar too.
     *
     * @return Collection<int, ParishEvent>
     */
    public function eventsBetween(string $from, string $until): Collection
    {
        return ParishEvent::query()
            ->active()
            ->with('days')
            ->where('event_status', '!=', StatusActivity::CANCELLED)
            ->whereDate('starts_on', '<=', $until)
            ->whereDate('ends_on', '>=', $from)
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * The same events laid out by the day they run on, each with that day's
     * hours, for a calendar grid. Skipped days are not on it.
     *
     * @return Collection<string, Collection<int, array{event: ParishEvent, start_time: string, end_time: ?string}>>
     */
    public function eventDaysBetween(string $from, string $until): Collection
    {
        return $this->eventsBetween($from, $until)
            ->flatMap(fn (ParishEvent $event) => $event->schedule()
                ->filter(fn (array $day) => $day['date']->toDateString() >= $from && $day['date']->toDateString() <= $until)
                ->map(fn (array $day) => ['date' => $day['date']->toDateString(), 'event' => $event, 'start_time' => $day['start_time'], 'end_time' => $day['end_time']]))
            ->sortBy(fn (array $day) => $day['date'].' '.$day['start_time'])
            ->groupBy('date');
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // LITURGY - only days the parish has entered and published.

    public function liturgicalDay(string $date): ?LiturgicalDay
    {
        return LiturgicalDay::query()->active()->onDate($date)->first();
    }

    /**
     * Published days in a span, keyed by their date string.
     *
     * @return Collection<string, LiturgicalDay>
     */
    public function liturgicalDays(string $from, string $until): Collection
    {
        return LiturgicalDay::query()->active()->between($from, $until)->get()
            ->keyBy(fn (LiturgicalDay $day) => $day->liturgical_date->toDateString());
    }

    /**
     * Published days that name a saint, newest first, optionally narrowed by name.
     */
    public function saints(?string $search = null): Builder
    {
        return LiturgicalDay::query()
            ->active()
            ->whereNotNull('saint_name')
            ->when(filled($search), fn ($query) => $query->where('saint_name', 'like', '%'.$search.'%'))
            ->orderByDesc('liturgical_date');
    }
}
