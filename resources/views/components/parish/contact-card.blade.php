{{--
    One person to contact under a post they hold - a society executive, a
    harvest committee seat. Takes the array User::contactCard() builds.

        <x-parish.contact-card :$contact />
--}}
@props(['contact'])

<div {{ $attributes->class('flex items-center gap-3 rounded-lg bg-slate-50 p-3 dark:bg-white/5') }}>
    @if ($contact['photo'])
        <img src="{{ $contact['photo'] }}" alt="{{ $contact['name'] }}" class="size-10 shrink-0 rounded-full object-cover" loading="lazy">
    @else
        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-slate-200 text-sm font-semibold text-slate-700 dark:bg-white/10 dark:text-slate-200" aria-hidden="true">{{ $contact['initials'] }}</span>
    @endif
    <div class="min-w-0 flex-1">
        <p class="truncate text-sm font-medium">{{ $contact['name'] }}</p>
        <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $contact['role'] }}</p>
        @if ($contact['phone'])
            <a href="tel:{{ preg_replace('/[^\d+]/', '', $contact['phone']) }}" class="mt-0.5 block truncate text-xs text-brand-700 hover:underline dark:text-brand-400">{{ $contact['phone'] }}</a>
        @endif
    </div>
    @if ($contact['email'])
        <flux:button size="xs" variant="ghost" icon="envelope" :href="'mailto:'.$contact['email']" :aria-label="__('Email :name', ['name' => $contact['name']])" class="shrink-0" />
    @endif
</div>
