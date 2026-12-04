@props(['heading', 'intro' => null])
<div class="mx-auto w-full max-w-md px-4 py-10 sm:py-16">
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-semibold tracking-tight">{{ $heading }}</h1>
        @if ($intro)
            <p class="mt-2 text-sm text-slate-600">{{ $intro }}</p>
        @endif
        <div class="mt-6">
            {{ $slot }}
        </div>
    </div>
    @isset($after)
        <div class="mt-6 text-center text-sm text-slate-600">{{ $after }}</div>
    @endisset
</div>
