{{--
    A single image chosen from the kit's image library, for a page using
    WithRecordEditor. Stores the library URL in $form[$key].

        <x-parish.image-pick key="image" :value="$form['image'] ?? null" label="Photograph" />

    The page must also render <livewire:livewire.library.image-picker /> once.
--}}
@props([
    'key' => 'image',
    'value' => null,
    'label' => null,
])

<flux:field>
    <flux:label>{{ $label ?? __('Image') }}</flux:label>
    <div class="mt-2 flex items-center gap-3">
        @if ($value)
            <img src="{{ $value }}" alt="{{ __('Chosen image') }}" class="h-16 w-16 rounded-lg object-cover">
        @else
            <span class="grid h-16 w-16 place-items-center rounded-lg border border-dashed border-slate-300 text-slate-400 dark:border-white/15"><flux:icon.photo /></span>
        @endif
        <div class="flex gap-2">
            <flux:button size="sm" type="button" icon="photo" wire:click="pickImage('{{ $key }}')">{{ $value ? __('Change') : __('Choose from library') }}</flux:button>
            @if ($value)
                <flux:button size="sm" type="button" variant="ghost" wire:click="$set('form.{{ $key }}', null)">{{ __('Remove') }}</flux:button>
            @endif
        </div>
    </div>
    <flux:error :name="'form.'.$key" />
</flux:field>
