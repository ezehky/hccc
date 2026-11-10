<?php

namespace App\Http\Controllers\Site;

use App\Enums\ProjectStageEnum;
use App\Enums\TransactionGroupEnum;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\MarkdownService;
use App\Services\ParishContentService;
use App\Services\ParishPaymentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        kSetSiteTitle('support-us', 'projects');

        // Only a real stage filters; anything else is the whole list.
        $stage = ProjectStageEnum::tryFrom((string) $request->query('stage', ''))?->value ?? '';

        return view('site.projects.index', [
            'stage' => $stage,
            'projects' => app(ParishContentService::class)->projects($stage ?: null),
        ]);
    }

    /**
     * A project. Progress is shown only when the parish has published a target and
     * switched progress on, and it counts verified money only - no pending
     * transfer, no failed card attempt, no invented donor count.
     */
    public function show(Project $project): View
    {
        abort_unless($project->status->isActive(), 404);

        $project->load('video');

        kSetSiteTitle('support-us', $project->title);

        return view('site.projects.show', [
            'project' => $project,
            'content' => app(MarkdownService::class)->richHtml($project->content),
            'raised' => $project->show_progress && $project->target_amount
                ? app(ParishPaymentService::class)->verifiedTotalFor($project, TransactionGroupEnum::PROJECT)
                : null,
            'photos' => $project->gallery ? app(ParishContentService::class)->albumImages($project->gallery)->limit(12)->get() : collect(),
        ]);
    }
}
