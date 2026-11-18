<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Outstation;
use App\Services\MassScheduleService;
use App\Services\OutstationService;
use App\Services\ParishContentService;
use App\Services\ParishProgrammeService;
use Illuminate\View\View;

class OutstationController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('outstations');

        return view('site.outstations.index', [
            'outstations' => app(OutstationService::class)->published(),
        ]);
    }

    /**
     * One outstation: its usual week of Masses, who serves it, the societies
     * that meet there and its announcements. A hidden one is not found.
     */
    public function show(Outstation $outstation): View
    {
        abort_unless($outstation->status->isActive(), 404);

        kSetSiteTitle('outstations', $outstation->name, format: false);

        $service = app(OutstationService::class);
        $community = $outstation->community;

        return view('site.outstations.show', [
            'outstation' => $outstation,
            'week' => app(MassScheduleService::class)->weeklyTemplate($outstation->id),
            // By office only - name and role, as every public executive is.
            'executive' => $service->executive($outstation),
            'societies' => $service->societiesAt($outstation),
            'programmes' => app(ParishProgrammeService::class)->bySection($outstation),
            'notices' => $community ? app(ParishContentService::class)->notices($community->id)->limit(4)->get() : collect(),
        ]);
    }
}
