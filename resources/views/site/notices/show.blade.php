<x-layouts.site>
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
            <a href="{{ route('notices') }}" class="text-sm font-medium text-brand-700 dark:text-brand-300">&larr; {{ __('All announcements') }}</a>
        </div>
    </article>
</div>
</x-layouts.site>
