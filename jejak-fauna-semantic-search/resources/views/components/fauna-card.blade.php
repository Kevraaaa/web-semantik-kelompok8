
@props(['fauna'])
@php
    $imageUrl = $fauna['gambar'] ?? '/images/fauna-placeholder.svg';
    $hasPhoto = ! str_contains($imageUrl, 'fauna-placeholder');

    if (str_starts_with($imageUrl, 'http://commons.wikimedia.org/wiki/Special:FilePath/')) {
        $imageUrl = str_replace('http://', 'https://', $imageUrl);
    }
    if (str_starts_with($imageUrl, 'https://commons.wikimedia.org/wiki/Special:FilePath/') && !str_contains($imageUrl, 'width=')) {
        $imageUrl .= str_contains($imageUrl, '?') ? '&width=800' : '?width=800';
    }
@endphp
<article class="fauna-card group overflow-hidden rounded-2xl border border-soft surface card-hover cursor-pointer"
    data-fauna-card data-slug="{{ $fauna['slug'] }}" tabindex="0" aria-label="Buka detail {{ $fauna['nama'] }}">
    <div class="fauna-visual relative h-52">
        <img class="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105"
            src="{{ $imageUrl }}" alt="{{ $fauna['alt_gambar'] ?? 'Foto ' . $fauna['nama'] }}" data-fauna-image
            referrerpolicy="no-referrer" @unless($hasPhoto) data-persist-placeholder @endunless loading="lazy" decoding="async">
        <span class="fauna-visual-placeholder" aria-hidden="true"><x-fauna-icon :fauna="$fauna" /></span>
        <div class="absolute inset-x-4 bottom-4 z-10 flex items-end justify-between gap-3">
            <p class="fauna-badge">{{ $fauna['kelompok'] }}</p>
            <x-favorite-button :slug="$fauna['slug']" />
        </div>
    </div>
    <div class="p-5">
        <div class="flex items-center gap-3">
            <x-fauna-icon :fauna="$fauna" />
            <div class="min-w-0">
                <h3 class="font-display text-xl leading-tight">{{ $fauna['nama'] }}</h3>
                <p class="mt-1 text-xs italic text-muted">{{ $fauna['nama_ilmiah'] }}</p>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
            <x-status-badge :status="$fauna['status_iucn']" />
            <span class="text-[.68rem] text-muted">{{ $fauna['ekosistem'] }}</span>
        </div>
    </div>
</article>