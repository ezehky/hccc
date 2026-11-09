<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Teaching;
use App\Services\ParishContentService;
use Illuminate\View\View;

class TeachingController extends Controller
{
    /**
     * One lesson, with the rest of its section beside it and previous / next
     * links, so the catechism can be read through in order. The list is the
     * Livewire page pages::site.teachings.index, so this is invokable.
     */
    public function __invoke(Teaching $teaching): View
    {
        abort_unless($teaching->status->isActive(), 404);

        kSetSiteTitle('sacraments', $teaching->title);

        $section = app(ParishContentService::class)->teachingBook($teaching->teaching_category)->get($teaching->teaching_category->value, collect());
        $position = $section->search(fn (Teaching $item) => $item->id === $teaching->id);

        return view('site.teachings.show', [
            'teaching' => $teaching,
            'category' => $teaching->teaching_category,
            'section' => $section,
            'previous' => $position > 0 ? $section->get($position - 1) : null,
            'next' => $position !== false ? $section->get($position + 1) : null,
        ]);
    }
}
