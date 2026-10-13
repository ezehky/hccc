{{--
    A status badge whose colour is always paired with words, so the state reads
    without relying on colour. Takes any enum using WithEnumHelpers.

        <x-parish.status :enum="$booking->status" />
--}}
@props(['enum'])

<flux:badge size="sm" :color="$enum->color()" {{ $attributes }}>{{ $enum->label() }}</flux:badge>
