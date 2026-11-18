<?php

use App\Models\Receipt;
use Livewire\Component;

/**
 * A paid receipt, printable. Rendered from the snapshot frozen at issue, never
 * from the live rows, so a later correction cannot quietly rewrite it.
 *
 * Shared by both workspaces: the payer sees their own receipt, and finance
 * staff see any receipt. Everyone else gets a 404.
 */
new class extends Component
{
    public Receipt $receipt;

    public function mount(Receipt $receipt): void
    {
        $user = auth()->user();

        $owns = $receipt->transaction->user_id !== null && $receipt->transaction->user_id === $user->id;
        $staff = $user->isAdmin() && kGate('finance.ledger', user: $user);

        abort_unless($owns || $staff, 404);

        $this->receipt = $receipt->load('transaction.refunds');

        kSetSiteTitle($user->isAdmin() ? 'finance' : 'transactions', $receipt->number);
    }
};
?>

@php($snap = $receipt->snapshot)

<div class="space-y-4">
    <div class="flex justify-end gap-2 print:hidden">
        <flux:button icon="printer" x-on:click="window.print()">{{ __('Print') }}</flux:button>
    </div>

    <article class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-8 print:border-0 print:p-0 dark:border-white/10 dark:bg-slate-900">
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-6 dark:border-white/10">
            <div>
                <p class="font-heading text-xl font-bold text-ink dark:text-white">{{ $snap['parish'] ?? '' }}</p>
                @if (filled($snap['address'] ?? null))<p class="text-sm whitespace-pre-line text-slate-500">{{ $snap['address'] }}</p>@endif
            </div>
            <div class="text-right">
                <p class="text-xs font-semibold tracking-wider text-brand-700 uppercase">{{ __('Official receipt') }}</p>
                <p class="font-heading text-lg font-bold tabular-nums">{{ $receipt->number }}</p>
            </div>
        </header>

        <dl class="grid gap-4 py-6 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">{{ __('Received from') }}</dt><dd class="font-medium">{{ $snap['payer'] }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Payment reference') }}</dt><dd class="font-medium tabular-nums">{{ $snap['reference'] }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Received on') }}</dt><dd class="font-medium">{{ filled($snap['received_at'] ?? null) ? \Carbon\CarbonImmutable::parse($snap['received_at'])->setTimezone(kParishTimezone())->format('j F Y') : '—' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Issued on') }}</dt><dd class="font-medium">{{ $receipt->issued_at->setTimezone(kParishTimezone())->format('j F Y') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Method') }}</dt><dd class="font-medium">{{ $snap['method'] }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Status') }}</dt><dd class="font-medium text-green-700">{{ __('Payment verified') }}</dd></div>
        </dl>

        <table class="w-full text-sm">
            <thead><tr class="border-b border-slate-200 text-left text-slate-500 dark:border-white/10"><th class="py-2 font-medium">{{ __('For') }}</th><th class="py-2 text-right font-medium">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($snap['items'] as $item)
                    <tr class="border-b border-slate-100 dark:border-white/5">
                        <td class="py-2">{{ $item['purpose'] }}@if ($item['detail'])<span class="block text-xs text-slate-500">{{ $item['detail'] }}</span>@endif</td>
                        <td class="py-2 text-right tabular-nums">{!! kMoneyFormat((float) $item['amount'], convert: false) !!}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><td class="pt-3 font-semibold">{{ __('Total') }} ({{ $snap['currency'] }})</td><td class="pt-3 text-right font-heading text-lg font-bold tabular-nums">{!! kMoneyFormat((float) $snap['amount'], convert: false) !!}</td></tr></tfoot>
        </table>

        @if ($receipt->transaction->refunds->where('status.value', 1)->isNotEmpty())
            <p class="mt-6 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ __('A refund has since been made against this payment. This receipt shows the payment as it was received.') }}</p>
        @endif

        <footer class="mt-8 text-xs text-slate-500">
            @if (filled($snap['verified_by'] ?? null)){{ __('Verified by :name.', ['name' => $snap['verified_by']]) }} @endif
            {{ __('Thank you for your generosity.') }}
        </footer>
    </article>
</div>
