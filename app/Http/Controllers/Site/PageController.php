<?php

namespace App\Http\Controllers\Site;

use App\Enums\OfficeHourGroupEnum;
use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Services\AppointmentService;
use App\Services\ParishContentService;
use App\Services\SiteConfigurationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public pages that belong to no section of their own: contact, the FAQ and
 * site search.
 */
class PageController extends Controller
{
    /**
     * Contact. Only details the parish has supplied are shown. There is no contact
     * form until a mail sender is configured and the parish decides who reads it -
     * a form that silently goes nowhere is worse than an email address.
     */
    public function contact(): View
    {
        kSetSiteTitle('contact');

        $hours = app(AppointmentService::class);

        return view('site.contact', [
            'locations' => app(SiteConfigurationService::class)->contactLocations(),
            'officeHours' => $hours->officeHours(OfficeHourGroupEnum::PARISH_OFFICE),
            'catechistHours' => $hours->officeHours(OfficeHourGroupEnum::CATECHIST_OFFICE),
            'catechists' => app(ParishContentService::class)->catechists(),
        ]);
    }

    public function faq(): View
    {
        kSetSiteTitle('faq');

        return view('site.faq', [
            'faqs' => Faq::query()->active()->inFlowOrder()->get(),
        ]);
    }

    /**
     * Site search, over published public content only. See
     * ParishContentService::search() for exactly which tables are asked.
     */
    public function search(Request $request): View
    {
        kSetSiteTitle('search');

        $q = trim((string) $request->query('q', ''));

        return view('site.search', [
            'q' => $q,
            'results' => app(ParishContentService::class)->search($q),
        ]);
    }
}
