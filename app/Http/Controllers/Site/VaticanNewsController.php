<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\VaticanNewsService;
use Illuminate\View\View;

/**
 * News from the Holy See, straight from the Vatican News feed. See
 * VaticanNewsService for how it is fetched and how long it is kept.
 */
class VaticanNewsController extends Controller
{
    public function index(): View
    {
        kSetSiteTitle('vatican-news');

        return view('site.vatican-news', [
            'stories' => app(VaticanNewsService::class)->latest(),
        ]);
    }
}
