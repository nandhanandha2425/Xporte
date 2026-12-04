@props(['name', 'label', 'type' => 'text', 'hint' => null, 'autocomplete' => null, 'required' => false])
@php($id = 'field-'.$name)
<div>
    <label for="{{ $id }}" class="block text-sm font-medium text-slate-800">
        {{ $label }} @unless ($required)<span class="font-normal text-slate-500">(optional)</span>@endunless
    </label>
    <input
        id="{{ $id }}"
        type="{{ $type }}"
        wire:model="{{ $name }}"
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($required) required @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
        {{ $attributes->class('mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20 aria-invalid:border-red-500') }}
    >
    @if ($hint)
        <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $id }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>
