<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\DirectoryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DirectoryController extends Controller
{
    /**
     * Find Me: parishioners who chose to be found, searched by name or member
     * number and narrowed by society or zone. Shows nobody until something is
     * searched for unless the parish lists everyone from the start, and of each
     * person only what they ticked on their own profile. A 404 while the
     * parish has the page switched off.
     */
    public function __invoke(Request $request): View
    {
        $service = app(DirectoryService::class);

        abort_unless($service->isEnabled(), 404);

        kSetSiteTitle('parish', 'find-me');

        $search = trim((string) $request->query('search', ''));
        $societies = $service->filterSocieties();
        $zones = $service->filterZones();

        // Only an id the page offers is used - anything else is no filter.
        $societyId = $societies->contains('id', (int) $request->query('society')) ? (int) $request->query('society') : null;
        $zoneId = $zones->contains('id', (int) $request->query('zone')) ? (int) $request->query('zone') : null;

        $results = $service->search($search, $societyId, $zoneId);

        return view('site.directory.index', [
            'search' => $search,
            'societyId' => $societyId,
            'zoneId' => $zoneId,
            'societies' => $societies,
            'zones' => $zones,
            'minSearch' => DirectoryService::MIN_SEARCH,
            'results' => $results,
            'entries' => $results ? collect($results->items())->map(fn ($user) => $service->entry($user)) : collect(),
        ]);
    }
}
