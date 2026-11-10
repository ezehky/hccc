<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\MediaPost;
use App\Services\ParishContentService;
use App\Services\SiteConfigurationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MediaPostController extends Controller
{
    /**
     * Activities: every published media post, newest occasion first. The
     * subject and "videos only" filters are query-string links, so a filtered
     * list can be shared - the old /videos address lands here with ?show=videos.
     *
     * The parish's livestream channels ride along at the top: they used to sit
     * on the Videos page this replaces.
     */
    public function index(Request $request): View
    {
        kSetSiteTitle('media', 'activities');

        $service = app(ParishContentService::class);
        $subjects = $service->mediaSubjects();

        // Only a subject that is actually in use filters anything.
        $subject = $subjects->contains($request->query('subject')) ? (string) $request->query('subject') : null;
        $videosOnly = $request->query('show') === 'videos';

        $posts = $service->mediaPosts($subject, $videosOnly)->paginate(12)->withQueryString();

        return view('site.activities.index', [
            'posts' => $posts,
            'covers' => $posts->getCollection()->mapWithKeys(fn (MediaPost $post) => [$post->id => $service->mediaPostCover($post)]),
            'subjects' => $subjects,
            'subject' => $subject,
            'videosOnly' => $videosOnly,
            'livestreams' => collect(app(SiteConfigurationService::class)->group('parish')['livestreams'] ?? [])
                ->filter(fn ($stream) => is_array($stream) && filled($stream['url'] ?? null))
                ->values(),
        ]);
    }

    /**
     * One post: its description, its photos in a grid that opens full size, and
     * its videos, each loaded only when somebody presses play.
     */
    public function show(MediaPost $mediaPost): View
    {
        abort_unless($mediaPost->status->isActive(), 404);

        kSetSiteTitle('media', $mediaPost->title);

        $service = app(ParishContentService::class);

        return view('site.activities.show', [
            'post' => $mediaPost,
            'photos' => $service->mediaPostPhotos($mediaPost),
            'videos' => $service->mediaPostVideos($mediaPost),
        ]);
    }
}
