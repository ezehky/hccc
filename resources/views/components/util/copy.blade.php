{{--
    A value with a button that copies it.

        <x-util.copy :value="$item->member_number" />

    The clipboard API needs a secure context, so a site served over plain http
    falls back to a hidden textarea and execCommand('copy').
--}}
@props([
    'value',
    'label' => null,
])

@if (filled($value))
    <span
        x-data="{
            copied: false,
            copy() {
                const text = @js((string) $value);
                const done = () => { this.copied = true; setTimeout(() => this.copied = false, 1500) };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done);
                    return;
                }
                const field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                document.execCommand('copy');
                field.remove();
                done();
            },
        }"
        {{ $attributes->class('inline-flex items-center gap-1.5') }}
    >
        <span>{{ $value }}</span>
        <button
            type="button"
            x-on:click.stop.prevent="copy()"
            :aria-label="copied ? @js(__('Copied')) : @js($label ?? __('Copy'))"
            class="grid size-6 place-items-center rounded text-slate-400 transition-colors hover:bg-slate-900/5 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-slate-200"
        >
            <flux:icon.document-duplicate variant="micro" x-show="! copied" />
            <flux:icon.check variant="micro" class="text-brand-600" x-show="copied" x-cloak />
        </button>
    </span>
@else
    —
@endif
