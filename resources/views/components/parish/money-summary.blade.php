{{--
    An offering or payment breakdown: line items and a total, the total always
    taken from the server-side quote rather than recomputed in the view.

        <x-parish.money-summary :lines="[['label' => '3 Masses', 'amount' => 3000]]" :total="3000" />
--}}
@props([
    'lines' => [],
    'total' => 0,
    'label' => null,
])

<dl {{ $attributes->class('divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white text-sm dark:divide-white/10 dark:border-white/10 dark:bg-slate-900') }}>
    @foreach ($lines as $line)
        <div class="flex items-start justify-between gap-4 px-4 py-3">
            <dt class="text-slate-600 dark:text-slate-300">{{ $line['label'] }}</dt>
            <dd class="text-right font-medium text-slate-800 tabular-nums dark:text-slate-100">{!! kMoneyFormat($line['amount'], convert: false) !!}</dd>
        </div>
    @endforeach
    <div class="flex items-center justify-between gap-4 bg-slate-50 px-4 py-3 dark:bg-white/[0.03]">
        <dt class="font-semibold text-ink dark:text-white">{{ $label ?? __('Total') }}</dt>
        <dd class="font-heading text-lg font-bold text-ink tabular-nums dark:text-white">{!! kMoneyFormat($total, convert: false) !!}</dd>
    </div>
</dl>
