<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\ParishEvent;
use App\Services\ParishContentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        kSetSiteTitle('parish-life', 'events');

        $when = $request->query('when') === 'past' ? 'past' : 'upcoming';
        $service = app(ParishContentService::class);

        return view('site.events.index', [
            'when' => $when,
            'events' => ($when === 'past' ? $service->pastEvents() : $service->upcomingEvents())->paginate(12)->withQueryString(),
        ]);
    }

    public function show(ParishEvent $event): View
    {
        // An unpublished event is not reachable by guessing its slug.
        abort_unless($event->status->isActive(), 404);

        $event->load('society', 'video', 'days');

        kSetSiteTitle('parish-life', $event->title);

        return view('site.events.show', [
            'event' => $event,
            'photos' => $event->gallery ? app(ParishContentService::class)->albumImages($event->gallery)->limit(12)->get() : collect(),
        ]);
    }
}
