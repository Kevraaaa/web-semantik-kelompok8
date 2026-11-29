<footer class="nature-panel border-t border-soft">
    <div class="container-page grid gap-10 py-12 md:grid-cols-[1.4fr_1fr_1fr_1.2fr]">
        <div>
            <a href="{{ route('home') }}" class="flex items-center gap-3 text-sm font-semibold">
                <img class="brand-logo h-8 w-auto" src="{{ asset('images/jejak-fauna-logo.png') }}" alt="" decoding="async">
                Jejak Fauna Kalimantan
            </a>
            <p class="mt-3 max-w-xs text-sm text-muted">Menjaga alam, menjaga kehidupan.</p>
        </div>
        <div>
            <h2 class="text-xs font-semibold uppercase tracking-widest text-fresh-grown">Sumber Data</h2>
            <ul class="mt-4 grid gap-2 text-sm text-muted"><li>IUCN Red List</li><li>BKSDA Kalimantan</li><li>GBIF</li></ul>
        </div>
        <div>
            <h2 class="text-xs font-semibold uppercase tracking-widest text-fresh-grown">Referensi</h2>
            <ul class="mt-4 grid gap-2 text-sm text-muted"><li>Kementerian LHK</li><li>WWF Indonesia</li><li>Data Keanekaragaman Hayati Indonesia</li></ul>
        </div>
        <div>
            <h2 class="text-xs font-semibold uppercase tracking-widest text-fresh-grown">Tentang Website</h2>
            <p class="mt-4 text-sm leading-6 text-muted">Ruang belajar bersama untuk mengenal satwa liar dan ekosistem hutan Kalimantan.</p>
            <div class="mt-4 flex gap-2" aria-label="Media sosial"><a class="social-link" href="#tentang" aria-label="Instagram">ig</a><a class="social-link" href="#tentang" aria-label="YouTube">▶</a><a class="social-link" href="#tentang" aria-label="X">𝕏</a></div>
        </div>
    </div>
    <div class="container-page flex flex-col justify-between gap-2 border-t border-soft py-4 text-xs text-muted sm:flex-row">
        <span>© {{ date('Y') }} Jejak Fauna Kalimantan. Untuk bumi yang lebih lestari.</span><span>Dirancang dengan kepedulian pada alam.</span>
    </div>
</footer>
