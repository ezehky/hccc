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
     * number. Shows nobody until something is searched for, and of each person
     * only what they ticked on their own profile.
     */
    public function __invoke(Request $request): View
    {
        kSetSiteTitle('parish', 'find-me');

        $service = app(DirectoryService::class);
        $search = trim((string) $request->query('search', ''));
        $results = $service->search($search);

        return view('site.directory.index', [
            'search' => $search,
            'minSearch' => DirectoryService::MIN_SEARCH,
            'results' => $results,
            'entries' => $results ? collect($results->items())->map(fn ($user) => $service->entry($user)) : collect(),
        ]);
    }
}
