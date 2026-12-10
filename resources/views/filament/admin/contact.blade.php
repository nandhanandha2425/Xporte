<dl class="grid grid-cols-1 gap-x-5 gap-y-3 text-sm sm:grid-cols-2">
    @foreach ($details as $field => $value)
        @if (is_scalar($value) && $value !== '')
            <div>
                <dt class="font-medium">{{ str($field)->headline() }}</dt>
                <dd class="whitespace-pre-wrap break-words">{{ $value }}</dd>
            </div>
        @endif
    @endforeach
</dl>
