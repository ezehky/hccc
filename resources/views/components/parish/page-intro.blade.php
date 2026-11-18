{{--
    The opening of every inner public page: breadcrumb, title, a short lead and
    the page's one primary action. An optional banner image runs above it, as on
    the Book a Mass design.

        <x-parish.page-intro eyebrow="Mass & Liturgy" title="Mass times" :crumbs="['Mass & Liturgy' => route('mass')]">
            Standard weekly Masses and this month's exceptions.
            <x-slot:actions>…</x-slot:actions>
        </x-parish.page-intro>
--}}
@props([
    'title',
    'eyebrow' => null,
    'crumbs' => [],
    'actions' => null,
    'image' => null,
    // What the banner shows; the page title when it is not said.
    'alt' => null,
])

<section class="bg-white dark:bg-navy-950">
    @if ($image)
        <div class="h-40 overflow-hidden sm:h-52">
            <img src="{{ $image }}" alt="{{ $alt ?? $title }}" class="h-full w-full object-cover">
        </div>
    @endif

    <div class="mx-auto w-full max-w-7xl px-4 pt-6 pb-8 sm:px-6 sm:pb-10">
        <nav aria-label="Breadcrumb" class="mb-5 text-xs text-slate-500 dark:text-slate-400">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-brand-600">{{ __('Home') }}</a></li>
                @foreach ($crumbs as $label => $link)
                    <li aria-hidden="true"><flux:icon.chevron-right variant="micro" class="size-3 text-slate-400" /></li>
                    <li><a href="{{ $link }}" class="hover:text-brand-600">{{ $label }}</a></li>
                @endforeach
                <li aria-hidden="true"><flux:icon.chevron-right variant="micro" class="size-3 text-slate-400" /></li>
                <li aria-current="page" class="font-medium text-navy-900 dark:text-slate-200">{{ $title }}</li>
            </ol>
        </nav>

        <div class="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
            <div class="max-w-3xl">
                <h1 class="font-heading text-4xl leading-tight font-semibold text-navy-900 sm:text-5xl dark:text-white">{{ $title }}</h1>
                @if ($slot->isNotEmpty())
                    <div class="mt-2 text-base leading-relaxed text-slate-600 dark:text-slate-300">{{ $slot }}</div>
                @endif
            </div>

            @if ($actions)
                <div class="flex shrink-0 flex-wrap gap-2">{{ $actions }}</div>
            @endif
        </div>
    </div>
</section>
