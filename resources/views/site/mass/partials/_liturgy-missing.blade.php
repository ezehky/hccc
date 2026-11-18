{{-- A date or span the parish has not entered yet, said honestly. Included by
     site.mass.resource; reads $topic from it. --}}
<div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
    <flux:icon :icon="$topic === 'saints' ? 'sparkles' : 'book-open'" class="mx-auto size-8 text-brand-500" />
    <p class="mt-3 font-heading text-xl font-semibold text-navy-900">
        {{ $topic === 'saints' ? __('No saint has been published for this date yet.') : __('The readings for this date have not been published yet.') }}
    </p>
</div>
