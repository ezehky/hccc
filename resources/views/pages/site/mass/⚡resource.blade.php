<?php

use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Daily readings, saint of the day and the liturgical calendar.
 *
 * No text is fabricated or scraped here. Each topic shows only what the parish
 * has configured - an approved source link, an editorial note - and an honest
 * "not configured" state otherwise. The liturgical calendar is also kept apart
 * from Mass times: a feast label never moves or cancels a Mass.
 */
new #[Layout('layouts::site')] class extends Component
{
    public string $topic = 'readings';

    public function mount(string $topic = 'readings'): void
    {
        $this->topic = \in_array($topic, ['readings', 'saints', 'calendar'], true) ? $topic : 'readings';

        kSetSiteTitle('mass-liturgy', $this->title());
    }

    public function title(): string
    {
        return match ($this->topic) {
            'saints' => __('Saint of the day'),
            'calendar' => __('Liturgical calendar'),
            default => __('Daily readings'),
        };
    }
};
?>

@php($source = (array) data_get($_configs, "parish.liturgy.{$topic}", []))

<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="$this->title()" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ kParishNow()->format('l, j F Y') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
        @if (filled($source['url'] ?? null) || filled($source['note'] ?? null))
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                @if (filled($source['note'] ?? null))
                    <p class="text-[15px] leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $source['note'] }}</p>
                @endif
                @if (filled($source['url'] ?? null))
                    <flux:button :href="$source['url']" target="_blank" rel="noopener" variant="primary" icon:trailing="arrow-top-right-on-square" class="mt-4">
                        {{ __('Open on :source', ['source' => $source['label'] ?? __('the official source')]) }}
                    </flux:button>
                    <p class="mt-3 text-xs text-slate-500">{{ __('Provided by :source. Content belongs to its publisher.', ['source' => $source['label'] ?? parse_url($source['url'], PHP_URL_HOST)]) }}</p>
                @endif
            </div>
        @else
            <x-parish.empty icon="book-open" :title="__('Not available yet')">
                {{ __('The parish has not yet chosen an approved source for this page.') }}
            </x-parish.empty>
        @endif

        @if ($topic === 'calendar')
            <p class="mt-6 text-sm text-slate-500">{{ __('Feast days do not change Mass times by themselves. For the actual Masses on a date, see') }} <a href="{{ route('mass.times') }}" wire:navigate class="font-medium text-lime-700 underline dark:text-lime-300">{{ __('Mass times') }}</a>.</p>
        @endif
    </div>
</div>
