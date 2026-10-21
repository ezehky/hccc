<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Vacancy;
use App\Services\MarkdownService;
use App\Services\ParishContentService;
use Illuminate\View\View;

class VacancyController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('parish-life', 'vacancies');

        return view('site.vacancies.index', [
            'vacancies' => app(ParishContentService::class)->openVacancies(),
        ]);
    }

    public function show(Vacancy $vacancy): View
    {
        abort_unless($vacancy->status->isActive(), 404);

        kSetSiteTitle('parish-life', $vacancy->title);

        $markdown = app(MarkdownService::class);

        return view('site.vacancies.show', [
            'vacancy' => $vacancy,
            'content' => $markdown->toHtml($vacancy->content),
            'howToApply' => $markdown->toHtml($vacancy->how_to_apply),
        ]);
    }
}
