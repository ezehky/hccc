{{--
    The upload dialog for a page using WithFileImport: the file field, what the
    file should carry (the slot), and the lines the last run could not use.

    <x-dashboard.import-modal :heading="__('Import zones')" :skipped="$importSkipped">
        {{ __('Columns headed name, and optionally description and status.') }}
    </x-dashboard.import-modal>

    Opened by WithFileImport::startImport(), which shows the modal named "importModal".
--}}
@props([
    'heading',
    'skipped' => [],
    'name' => 'importModal',
])

<flux:modal :name="$name" class="modal-sm">
    <form wire:submit="import" class="space-y-4">
        <flux:heading size="lg">{{ $heading }}</flux:heading>

        <flux:text>{{ $slot }}</flux:text>

        <x-form.file-field
            wire:model="importFile"
            :label="__('Spreadsheet')"
            :formats="__('CSV or XLSX')"
            maxSize="2 MB"
            accept=".csv,.txt,.xlsx"
        />

        @if ($skipped)
            <flux:callout icon="exclamation-triangle" variant="warning">
                <flux:callout.text>
                    <span class="font-medium">{{ trans_choice(':count row could not be used.|:count rows could not be used.', count($skipped)) }}</span>

                    <ul class="mt-2 list-inside list-disc space-y-1">
                        @foreach (array_slice($skipped, 0, 10) as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>

                    @if (count($skipped) > 10)
                        <p class="mt-2">{{ __('…and :count more.', ['count' => count($skipped) - 10]) }}</p>
                    @endif
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="flex justify-end gap-3">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="import, importFile">{{ __('Import') }}</flux:button>
        </div>
    </form>
</flux:modal>
