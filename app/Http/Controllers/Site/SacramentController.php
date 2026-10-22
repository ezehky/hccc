<?php

namespace App\Http\Controllers\Site;

use App\Enums\SacramentEnum;
use App\Http\Controllers\Controller;
use App\Models\Sacrament;
use App\Services\MarkdownService;
use App\Services\ParishContentService;
use Illuminate\View\View;

class SacramentController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('sacraments');

        return view('site.sacraments.index', [
            // Every sacrament, published or not: the seven can always be named, but a
            // page only links through once the parish office has approved its content.
            'pages' => Sacrament::query()->get()->keyBy(fn (Sacrament $page) => $page->sacrament->value),
        ]);
    }

    public function show(string $sacrament): View
    {
        $case = SacramentEnum::tryFrom($sacrament);

        abort_unless((bool) $case, 404);

        $page = Sacrament::query()->where('sacrament', $case)->active()->firstOrFail();

        kSetSiteTitle('sacraments', $case->label());

        $markdown = app(MarkdownService::class);

        return view('site.sacraments.show', [
            'page' => $page,
            'requirements' => $markdown->toHtml($page->requirements),
            'preparation' => $markdown->toHtml($page->preparation),
        ]);
    }

    /**
     * Banns: marriages, and candidates for investiture into a knighthood. Only
     * approved banns inside their publication window, and only the fields the
     * tables hold - names, parishes and the order, never an address, a phone
     * number or an identity document.
     */
    public function banns(): View
    {
        kSetSiteTitle('sacraments', 'banns-and-knighthood');

        $service = app(ParishContentService::class);

        return view('site.banns', [
            'banns' => $service->banns(),
            'knighthoods' => $service->knighthoodBanns(),
        ]);
    }
}
