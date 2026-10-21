{{-- A date or span the parish has not entered yet. Honest about it, and points
     to the approved external source when one is configured. Included by
     site.mass.resource; reads $source and $topic from it. --}}
<div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
    <flux:icon :icon="$topic === 'saints' ? 'sparkles' : 'book-open'" class="mx-auto size-8 text-lime-500" />
    <p class="mt-3 font-heading text-xl font-semibold text-navy-900">
        {{ $topic === 'saints' ? __('No saint has been published for this date yet.') : __('The readings for this date have not been published yet.') }}
    </p>
    @if (filled($source['note'] ?? null))
        <p class="mx-auto mt-2 max-w-xl text-sm whitespace-pre-line text-slate-600">{{ $source['note'] }}</p>
    @endif
    @if (filled($source['url'] ?? null))
        <flux:button :href="$source['url']" target="_blank" rel="noopener" variant="primary" icon:trailing="arrow-top-right-on-square" class="mt-5">
            {{ __('Open on :source', ['source' => $source['label'] ?: __('the official source')]) }}
        </flux:button>
        <p class="mt-3 text-xs text-slate-500">{{ __('Provided by :source. Content belongs to its publisher.', ['source' => $source['label'] ?: parse_url($source['url'], PHP_URL_HOST)]) }}</p>
    @endif
</div>
