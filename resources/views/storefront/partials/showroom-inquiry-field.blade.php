@php([$name, $label, $type, $autocomplete, $maximum, $required, $example] = $field)
<div class="min-w-0">
    <label for="inquiry-{{ $name }}" class="block text-sm font-semibold text-slate-800">
        {{ $label }} @unless ($required)<span class="font-normal text-slate-600">(optional)</span>@endunless
    </label>
    <input id="inquiry-{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $inquiryOld($name, $inquiryDefaults[$name] ?? '') }}"
        autocomplete="{{ $autocomplete }}" maxlength="{{ $maximum }}" placeholder="{{ $example }}" @if ($required) required @endif
        @error($name, 'showroomInquiry') aria-invalid="true" aria-describedby="inquiry-{{ $name }}-error" @enderror
        class="storefront-input mt-1 aria-invalid:border-red-500">
    @error($name, 'showroomInquiry')
        <p id="inquiry-{{ $name }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>
