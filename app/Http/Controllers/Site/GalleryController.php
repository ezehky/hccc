<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\ParishContentService;
use Illuminate\View\View;

class GalleryController extends Controller
{
    /**
     * Parish albums: the system folders in the image library an administrator has
     * made public. Transfer slips and other private documents are on a separate
     * private disk and can never be filed into one of these.
     */
    public function index(): View
    {
        kSetSiteTitle('news', 'gallery');

        return view('site.gallery.index', [
            'albums' => app(ParishContentService::class)->albums()
                ->withCount(['images' => fn ($query) => $query->where('visibility', 'public')])
                ->paginate(12),
        ]);
    }

    public function show(int $folder): View
    {
        $service = app(ParishContentService::class);

        // Only a public parish album; a member's folder or a private one is a 404.
        $album = $service->albums()->whereKey($folder)->firstOrFail();

        kSetSiteTitle('news', $album->name);

        return view('site.gallery.show', [
            'album' => $album,
            'photos' => $service->albumImages($album)->paginate(24),
        ]);
    }

    /**
     * Videos from the kit's video library - references, never uploads, rebuilt from
     * provider and id on every render. No live indicator is shown unless the parish
     * has configured livestream channels, and even then they are links, not a claim
     * that something is broadcasting right now.
     */
    public function videos(): View
    {
        kSetSiteTitle('news', 'videos');

        return view('site.videos', [
            'videos' => app(ParishContentService::class)->videos()->paginate(12),
        ]);
    }
}
