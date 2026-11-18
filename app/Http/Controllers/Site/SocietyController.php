<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Services\ParishContentService;
use App\Services\ZoneService;
use Illuminate\Http\RedirectResponse;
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

    public function show(Society $society): View|RedirectResponse
    {
        abort_unless($society->status->isActive(), 404);

        if ($society->isZone()) {
            return redirect()->route('zones.show', $society, 301);
        }

        // An outstation's community is read about on the outstation's own page.
        if ($society->isOutstation()) {
            return $society->outstation ? redirect()->route('outstations.show', $society->outstation, 301) : abort(404);
        }

        return $this->page($society);
    }

    /**
     * The published zones. Named zones show their name; the number stays on the
     * card for anybody who knows the zone by it.
     */
    public function zones(): View
    {
        kSetSiteTitle('parish', 'zones');

        return view('site.zones.index', [
            'zones' => app(ZoneService::class)->publicZones()->load('zone:id,name,display_name'),
        ]);
    }

    public function zone(Society $society): View
    {
        abort_unless($society->isZone() && $society->status->isActive(), 404);

        return $this->page($society->load('zone:id,name,display_name'));
    }

    /**
     * One society's or one zone's public page - the same page for both.
     */
    private function page(Society $society): View
    {
        kSetSiteTitle('parish', $society->isZone() ? 'zones' : 'societies', $society->name);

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
