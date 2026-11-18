<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\ParishProgrammeService;
use Illuminate\View\View;

class ProgrammeController extends Controller
{
    /**
     * Everything that recurs besides Mass, section by section. Mass times have
     * their own page, linked from here.
     */
    public function index(): View
    {
        kSetSiteTitle('parish', 'programmes');

        return view('site.programmes.index', [
            'sections' => app(ParishProgrammeService::class)->bySection(),
        ]);
    }
}
