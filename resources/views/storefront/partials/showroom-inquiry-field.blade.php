@php([$name, $label, $type, $autocomplete, $maximum, $required, $example] = $field)
<div class="inquiry-field">
    <div @class(['inquiry-control', 'inquiry-control-float' => $example === ''])>
        <label for="inquiry-{{ $name }}" class="inquiry-label">
            {{ $label }} @unless ($required)<span>(optional)</span>@endunless
        </label>
        <input id="inquiry-{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $inquiryOld($name, $inquiryDefaults[$name] ?? '') }}"
            autocomplete="{{ $autocomplete }}" maxlength="{{ $maximum }}" placeholder="{{ $example === '' ? ' ' : $example }}" @if ($required) required @endif
            @error($name, 'showroomInquiry') aria-invalid="true" aria-describedby="inquiry-{{ $name }}-error" @enderror
            class="inquiry-input">
        @if ($required)
            @svg('heroicon-o-check', 'inquiry-valid', ['aria-hidden' => 'true'])
        @endif
    </div>
    @error($name, 'showroomInquiry')
        <p id="inquiry-{{ $name }}-error" class="inquiry-error">{{ $message }}</p>
    @enderror
</div>
