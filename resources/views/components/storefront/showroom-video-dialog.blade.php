<dialog id="supplier-video-dialog" aria-labelledby="supplier-video-title" class="m-auto w-[min(56rem,calc(100%-1.5rem))] max-w-none overflow-hidden rounded-2xl border-0 bg-slate-950 p-0 text-white shadow-2xl backdrop:bg-slate-950/70">
    <div class="flex items-center justify-between gap-3 px-4 py-2.5">
        <h2 id="supplier-video-title" class="min-w-0 truncate text-sm font-semibold">Showroom tour</h2>
        <button type="button" data-dialog-close aria-label="Close video" class="grid size-11 shrink-0 cursor-pointer place-items-center rounded-lg text-white hover:bg-white/10">
            @svg('heroicon-o-x-mark', 'size-5', ['aria-hidden' => 'true'])
        </button>
    </div>
    <iframe id="supplier-video-frame" title="Showroom tour" class="aspect-video w-full bg-black" referrerpolicy="strict-origin-when-cross-origin" allow="fullscreen" allowfullscreen></iframe>
    <video id="supplier-video-file" class="aspect-video w-full bg-black" controls playsinline hidden></video>
</dialog>
