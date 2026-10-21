<?php

use App\Enums\TransactionGroupEnum;
use App\Models\Project;
use App\Services\MarkdownService;
use App\Services\ParishContentService;
use App\Services\ParishPaymentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * A project. Progress is shown only when the parish has published a target and
 * switched progress on, and it counts verified money only - no pending
 * transfer, no failed card attempt, no invented donor count.
 */
new #[Layout('layouts::site')] class extends Component
{
    public Project $project;

    public function mount(Project $project): void
    {
        abort_unless($project->status->isActive(), 404);

        $this->project = $project->load('video');

        kSetSiteTitle('support-us', $project->title);
    }

    #[Computed]
    public function raised(): ?float
    {
        return $this->project->show_progress && $this->project->target_amount
            ? app(ParishPaymentService::class)->verifiedTotalFor($this->project, TransactionGroupEnum::PROJECT)
            : null;
    }

    #[Computed]
    public function photos(): Collection
    {
        return $this->project->gallery ? app(ParishContentService::class)->albumImages($this->project->gallery)->limit(12)->get() : collect();
    }

    public function html(?string $markdown): string
    {
        return $markdown ? app(MarkdownService::class)->toHtml($markdown) : '';
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="$project->project_stage->label()" :title="$project->title" :crumbs="[__('Projects') => route('projects')]">
        {{ $project->summary }}
        @if ($project->isCollecting())
            <x-slot:actions>
                <flux:button :href="route('give', ['project_id' => $project->id])" variant="primary" icon="heart">{{ __('Donate to project') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <article class="space-y-6 lg:col-span-2">
            @if ($project->image)
                <img src="{{ $project->imageUrl() }}" alt="{{ $project->title }}" class="w-full rounded-2xl object-cover">
            @endif
            <div class="markdown-prose">{!! $this->html($project->content) !!}</div>

            @if ($project->video)
                <div class="aspect-video overflow-hidden rounded-2xl">
                    <iframe src="{{ $project->video->embedUrl() }}" title="{{ $project->video->title }}" class="h-full w-full" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
            @endif

            @if ($this->photos->isNotEmpty())
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach ($this->photos as $photo)
                        <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?? '' }}" loading="lazy" class="aspect-square rounded-xl object-cover">
                    @endforeach
                </div>
            @endif
        </article>

        <aside class="space-y-5">
            @if ($this->raised !== null)
                @php($percent = min(100, round($this->raised / max(1, (float) $project->target_amount) * 100)))
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-slate-900">
                    <p class="text-xs font-semibold tracking-wider text-lime-700 uppercase dark:text-lime-300">{{ __('Verified progress') }}</p>
                    <p class="mt-2 font-heading text-2xl font-bold text-ink dark:text-white">{!! kMoneyFormat($this->raised, convert: false) !!}</p>
                    <p class="text-sm text-slate-500">{{ __('of :target target', ['target' => html_entity_decode(kMoneyFormat($project->target_amount, convert: false))]) }}</p>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="h-full rounded-full bg-lime-600" style="width: {{ $percent }}%"></div>
                    </div>
                </div>
            @endif
            @unless ($project->isCollecting())
                <p class="rounded-2xl bg-slate-100 p-5 text-sm text-slate-600 dark:bg-white/5 dark:text-slate-300">{{ $project->project_stage->isPlanned() ? __('This project has been announced but is not yet collecting donations.') : __('This project is not collecting donations.') }}</p>
            @endunless
        </aside>
    </div>
</div>
