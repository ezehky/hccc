<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Services\ParishContentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SocietyController extends Controller
{
    /**
     * The society directory. Approved descriptions and public contact routes only -
     * never a membership list or an officer's private phone number.
     */
    public function index(Request $request): View
    {
        kSetSiteTitle('parish', 'societies');

        $search = trim((string) $request->query('search', ''));
        $group = (string) $request->query('group', '');

        return view('site.societies.index', [
            'search' => $search,
            'group' => $group,
            'societies' => app(ParishContentService::class)->societies()
                ->when($group, fn ($list) => $list->filter(fn ($society) => $society->society_group->value === $group))
                ->when($search, fn ($list) => $list->filter(fn ($society) => str_contains(mb_strtolower($society->name.' '.$society->summary), mb_strtolower($search))))
                ->values(),
        ]);
    }

    public function show(Society $society): View
    {
        abort_unless($society->status->isActive(), 404);

        kSetSiteTitle('parish', 'societies', $society->name);

        $service = app(ParishContentService::class);

        return view('site.societies.show', [
            'society' => $society,
            // Executives are public by their office only - name and role, nothing else.
            'executives' => $society->officers()->current()->with('user:id,name')->get(),
            'notices' => $service->notices($society->id)->limit(4)->get(),
            'events' => $service->upcomingEvents()->where('society_id', $society->id)->limit(4)->get(),
        ]);
    }
}
