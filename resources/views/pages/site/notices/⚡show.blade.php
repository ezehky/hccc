<?php

use App\Models\Notice;
use App\Services\ParishContentService;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One announcement. Looked up through the published query only, so a draft, a
 * submitted society notice, a pending revision or an expired notice is a 404
 * here exactly as it is absent from the list.
 */
new #[Layout('layouts::site')] class extends Component
{
    public Notice $notice;

    public function mount(string $slug): void
    {
        $this->notice = app(ParishContentService::class)->notices()->where('slug', $slug)->firstOrFail();

        kSetSiteTitle('parish-life', $this->notice->title);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="$notice->society?->name ?? __('Parish notice')" :title="$notice->title" :crumbs="[__('Announcements') => route('notices')]">
        {{ ($notice->publish_at ?? $notice->created_at)->setTimezone(kParishTimezone())->format('j F Y') }}
    </x-parish.page-intro>

    <article class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
        @if ($notice->image)
            <img src="{{ $notice->imageUrl() }}" alt="{{ $notice->title }}" class="mb-8 w-full rounded-2xl object-cover">
        @endif
        <div class="rich-prose">{!! $notice->body !!}</div>

        <div class="mt-10 border-t border-slate-200 pt-6 dark:border-white/10">
            <a href="{{ route('notices') }}" class="text-sm font-medium text-lime-700 dark:text-lime-300">&larr; {{ __('All announcements') }}</a>
        </div>
    </article>
</div>
