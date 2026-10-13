<?php

use App\Models\Vacancy;
use App\Services\MarkdownService;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public Vacancy $vacancy;

    public function mount(Vacancy $vacancy): void
    {
        abort_unless($vacancy->status->isActive(), 404);

        $this->vacancy = $vacancy;

        kSetSiteTitle('parish-life', $vacancy->title);
    }

    public function html(?string $markdown): string
    {
        return $markdown ? app(MarkdownService::class)->toHtml($markdown) : '';
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Vacancy')" :title="$vacancy->title" :crumbs="[__('Vacancies') => route('vacancies')]">
        {{ $vacancy->closes_on ? __('Closes :date', ['date' => $vacancy->closes_on->format('l j F Y')]) : __('Open until filled') }}
    </x-parish.page-intro>

    <article class="mx-auto w-full max-w-3xl space-y-8 px-4 py-12 sm:px-6">
        @unless ($vacancy->isOpen())
            <flux:callout variant="warning" icon="clock">{{ __('This vacancy has closed.') }}</flux:callout>
        @endunless
        <div class="markdown-prose">{!! $this->html($vacancy->content) !!}</div>
        @if ($vacancy->how_to_apply)
            <section class="rounded-2xl bg-lime-50 p-6 dark:bg-lime-500/10">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('How to apply') }}</h2>
                <div class="markdown-prose mt-2">{!! $this->html($vacancy->how_to_apply) !!}</div>
            </section>
        @endif
    </article>
</div>
