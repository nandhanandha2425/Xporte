@props(['title' => null])
@php
    $user = auth()->user();
    $pageTitle = filled($title) ? $title.' · '.config('app.name') : config('app.name').' · B2B sourcing made simple';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    @isset($meta)
        {{ $meta }}
    @endisset
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col font-sans text-slate-900 antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow">Skip to content</a>

    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('home') }}" class="flex items-center gap-2 text-lg font-semibold tracking-tight" wire:navigate>
                <span aria-hidden="true" class="grid size-8 place-items-center rounded-lg bg-brand-600 text-sm font-bold text-white">M</span>
                <span>{{ config('app.name') }}</span>
            </a>

            <nav aria-label="Account" class="flex items-center gap-2 text-sm font-medium">
                @if ($user === null)
                    <a href="{{ route('login') }}" class="rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100" wire:navigate>Sign in</a>
                    <a href="{{ route('register') }}" class="rounded-lg bg-brand-600 px-3 py-2 text-white hover:bg-brand-700" wire:navigate>Create account</a>
                @elseif ($user->isCustomer())
                    <a href="{{ route('account') }}" class="rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100" wire:navigate>Your account</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100">Sign out</button>
                    </form>
                @elseif ($user->isVendor())
                    <a href="{{ url('/vendor') }}" class="rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100">Supplier Centre</a>
                @else
                    <a href="{{ url('/admin') }}" class="rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100">Admin</a>
                @endif
            </nav>
        </div>
    </header>

    @if (session('status'))
        <div role="status" class="border-b border-emerald-200 bg-emerald-50">
            <p class="mx-auto max-w-7xl px-4 py-3 text-sm text-emerald-800 sm:px-6 lg:px-8">{{ session('status') }}</p>
        </div>
    @endif

    <main id="main" class="flex-1">
        {{ $slot }}
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-6 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <p>&copy; {{ now()->year }} {{ config('app.name') }}. Every quotation is handled by our team.</p>
            <a href="{{ url('/vendor/login') }}" class="hover:text-slate-700">Supplier sign in</a>
        </div>
    </footer>
</body>
</html>
