<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Vacancy;
use App\Services\ParishContentService;
use Illuminate\View\View;

class VacancyController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('media', 'vacancies');

        return view('site.vacancies.index', [
            'vacancies' => app(ParishContentService::class)->openVacancies(),
        ]);
    }

    public function show(Vacancy $vacancy): View
    {
        abort_unless($vacancy->status->isActive(), 404);

        kSetSiteTitle('media', $vacancy->title);

        return view('site.vacancies.show', ['vacancy' => $vacancy]);
    }
}
