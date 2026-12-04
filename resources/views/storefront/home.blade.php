<x-layouts::app>
    <section class="bg-white">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
            <p class="text-sm font-semibold uppercase tracking-wide text-brand-700">B2B sourcing</p>
            <h1 class="mt-3 max-w-2xl text-4xl font-semibold tracking-tight sm:text-5xl">Source from verified suppliers. We handle every quotation.</h1>
            <p class="mt-4 max-w-xl text-lg text-slate-600">White labeling, pre-order and ready-to-ship products, with one marketplace team managing your request from brief to offer.</p>
        </div>
    </section>

    <section aria-labelledby="categories-heading" class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <h2 id="categories-heading" class="text-xl font-semibold tracking-tight">Categories</h2>
        @if ($categories->isEmpty())
            <p class="mt-4 text-sm text-slate-600">Categories will appear here soon.</p>
        @else
            <ul class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($categories as $category)
                    <li class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p class="font-medium">{{ $category->name }}</p>
                        @if ($category->children !== [])
                            <p class="mt-1 text-sm text-slate-500">{{ collect($category->children)->take(3)->pluck('name')->join(', ') }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts::app>
