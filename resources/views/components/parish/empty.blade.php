{{--
    An honest empty state. Used wherever parish content has not been supplied
    yet, so a missing fact reads as missing rather than as a blank gap or an
    invented placeholder.

        <x-parish.empty icon="calendar" title="No upcoming events">Check back soon.</x-parish.empty>
--}}
@props([
    'title',
    'icon' => 'information-circle',
])

<div {{ $attributes->class('rounded-2xl border border-dashed border-slate-300 bg-white/60 px-6 py-10 text-center dark:border-white/15 dark:bg-white/[0.03]') }}>
    <flux:icon :icon="$icon" class="mx-auto h-8 w-8 text-slate-400" />
    <p class="mt-3 font-heading text-base font-semibold text-ink dark:text-white">{{ $title }}</p>
    @if ($slot->isNotEmpty())
        <div class="mx-auto mt-1 max-w-md text-sm text-slate-500 dark:text-slate-400">{{ $slot }}</div>
    @endif
</div>
