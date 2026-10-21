<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Services\ParishContentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NoticeController extends Controller
{
    public function index(Request $request): View
    {
        kSetSiteTitle('parish-life', 'announcements');

        $society = $request->query('society') ? (string) $request->query('society') : null;
        $societyId = $society ? Society::query()->active()->where('slug', $society)->value('id') : null;

        return view('site.notices.index', [
            'society' => $society,
            'notices' => app(ParishContentService::class)->notices($societyId)->paginate(12)->withQueryString(),
            'societies' => Society::query()->active()->whereHas('notices', fn ($query) => $query->published())->orderBy('name')->get(),
        ]);
    }

    /**
     * One announcement. Looked up through the published query only, so a draft, a
     * submitted society notice, a pending revision or an expired notice is a 404
     * here exactly as it is absent from the list.
     */
    public function show(string $slug): View
    {
        $notice = app(ParishContentService::class)->notices()->where('slug', $slug)->firstOrFail();

        kSetSiteTitle('parish-life', $notice->title);

        return view('site.notices.show', ['notice' => $notice]);
    }
}
