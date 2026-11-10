<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\ParishContentService;
use Illuminate\View\View;

class GalleryController extends Controller
{
    /**
     * One public library folder, on its own. The Gallery index is gone - the
     * Activities page replaced it - but a parish history milestone still links
     * to the folder of its photographs, and that link keeps working.
     */
    public function show(int $folder): View
    {
        $service = app(ParishContentService::class);

        // Only a public parish album; a member's folder or a private one is a 404.
        $album = $service->albums()->whereKey($folder)->firstOrFail();

        kSetSiteTitle('media', $album->name);

        return view('site.gallery.show', [
            'album' => $album,
            'photos' => $service->albumImages($album)->paginate(24),
        ]);
    }
}
