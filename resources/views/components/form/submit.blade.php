@props(['action', 'label', 'busy' => 'Please wait…'])
<button type="submit" wire:loading.attr="disabled" wire:target="{{ $action }}"
    {{ $attributes->class('flex w-full items-center justify-center rounded-lg bg-brand-600 px-4 py-3 text-base font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-60') }}>
    <span wire:loading.remove wire:target="{{ $action }}">{{ $label }}</span>
    <span wire:loading wire:target="{{ $action }}">{{ $busy }}</span>
</button>
