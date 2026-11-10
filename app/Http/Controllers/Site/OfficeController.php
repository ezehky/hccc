<?php

namespace App\Http\Controllers\Site;

use App\Enums\OfficeHourGroupEnum;
use App\Http\Controllers\Controller;
use App\Models\IntentionType;
use App\Models\OfficeService;
use App\Services\AppointmentService;
use App\Services\ParishContentService;
use Illuminate\View\View;

class OfficeController extends Controller
{
    /**
     * The catechist office, as the public sees it: guidance, hours and how direct
     * payment works. The private queues - today's intentions, transfer slips - live
     * in the staff dashboard and nowhere here.
     */
    public function catechist(): View
    {
        kSetSiteTitle('parish', 'catechist-office');

        return view('site.offices.catechist', [
            'hours' => app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::CATECHIST_OFFICE),
            'types' => IntentionType::query()->active()->inFlowOrder()->get(),
            'catechists' => app(ParishContentService::class)->catechists(),
        ]);
    }

    /**
     * The parish office. Reception hours and each bookable service's own hours are
     * shown apart: the office being open says nothing about whether a priest is.
     */
    public function parish(): View
    {
        kSetSiteTitle('parish', 'parish-office');

        return view('site.offices.parish', [
            'hours' => app(AppointmentService::class)->officeHours(OfficeHourGroupEnum::PARISH_OFFICE),
            'services' => OfficeService::query()->active()->inFlowOrder()->with('hours')->get(),
        ]);
    }
}
