@extends('layouts.app')
@section('title', 'Peta Persebaran — Jejak Fauna Kalimantan')
@section('page', 'map')
@section('content')
    <section class="container-page pb-20 pt-10">
        <div class="map-page-header mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <p class="eyebrow">Menyusuri ruang hidup</p>
                    <h1 class="font-display mt-2 text-3xl sm:text-4xl leading-tight">Peta Persebaran</h1>
                    <p class="mt-3 max-w-2xl text-sm leading-6 text-muted">Telusuri catatan observasi fauna yang teragregasi
                        ke provinsi. Wilayah yang diarsir menunjukkan bukti observasi, bukan seluruh rentang sebaran spesies;
                        koordinat rinci tidak dipublikasikan.</p>
                </div>
                <a class="btn-secondary shrink-0" href="{{ route('explore') }}">⌕ Eksplorasi fauna</a>
            </div>
        </div>

        <div class="map-layout">
            <!-- Map section -->
            <div class="map-frame-wrapper">
                <div class="map-frame overflow-hidden rounded-3xl border border-soft surface p-2">
                    <div class="map-stage-caption flex items-center justify-between gap-3 px-3 pb-3 pt-2 sm:px-4">
                        <div>
                            <p class="eyebrow">Peta interaktif</p>
                            <h2 class="font-display mt-1 text-lg sm:text-xl leading-tight">Bentang alam Kalimantan</h2>
                        </div>
                        <span class="map-provider-chip shrink-0">⌖ Leaflet · OpenStreetMap</span>
                    </div>
                    <div class="map-canvas-wrapper relative">
                        <div class="map-canvas rounded-2xl" data-map aria-label="Peta interaktif Pulau Kalimantan"></div>
                    </div>
                </div>
            </div>

            <!-- Aside panel: filter, legenda, hasil -->
            <aside class="map-aside grid content-start gap-4">
                <div class="map-info-card rounded-2xl border border-soft surface p-5">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-display text-xl">Filter peta</h2>
                        <button class="text-xs text-fresh-grown hover:underline" type="button" data-map-reset>Reset</button>
                    </div>
                    <div class="mt-4 grid gap-3">
                        <label class="field-group grid gap-1.5 text-sm font-semibold text-text">
                            Spesies
                            <select class="field text-sm font-normal" data-map-filter="slug">
                                <option value="">Semua fauna</option>
                            </select>
                        </label>
                        <label class="field-group grid gap-1.5 text-sm font-semibold text-text">
                            Kelompok fauna
                            <select class="field text-sm font-normal" data-map-filter="kelompok">
                                <option value="">Semua kelompok</option>
                            </select>
                        </label>
                        <label class="field-group grid gap-1.5 text-sm font-semibold text-text">
                            Status konservasi
                            <select class="field text-sm font-normal" data-map-filter="status">
                                <option value="">Semua status</option>
                            </select>
                        </label>
                        <label class="field-group grid gap-1.5 text-sm font-semibold text-text">
                            Habitat
                            <select class="field text-sm font-normal" data-map-filter="habitat">
                                <option value="">Semua habitat</option>
                            </select>
                        </label>
                        <label class="field-group grid gap-1.5 text-sm font-semibold text-text">
                            Provinsi dengan catatan observasi
                            <select class="field text-sm font-normal" data-map-filter="provinsi">
                                <option value="">Semua provinsi</option>
                            </select>
                        </label>
                    </div>
                </div>

                <div class="map-info-card rounded-2xl border border-soft surface p-5">
                    <h2 class="font-display text-xl">Legenda peta</h2>
                    <div class="mt-4 grid gap-3 text-xs text-muted">
                        <span class="flex items-center gap-2"><span class="h-3 w-3 rounded-sm border border-lime-200 bg-lime-700/50"
                                aria-hidden="true"></span> Wilayah dengan rekaman observasi teragregasi</span>
                        <span class="flex items-center gap-2"><span class="w-5 border-t border-dashed border-stone-300"
                                aria-hidden="true"></span> Batas administrasi — sumber geoBoundaries</span>
                    </div>
                    <p class="mt-3 text-xs leading-5 text-muted" data-map-distribution-status role="status">Memeriksa
                        ketersediaan catatan observasi provinsi.</p>
                    <p class="mt-4 rounded-xl border border-amber-300/25 bg-amber-950/20 p-3 text-xs leading-5 text-amber-100">
                        Poligon merangkum provinsi tempat GBIF mencatat kecocokan nama ilmiah spesies. Ini bukan rentang sebaran, dan koordinat presisi tidak ditampilkan.
                    </p>
                </div>
            </aside>
        </div>

        <!-- Hasil: fauna yang cocok dengan filter, dalam grid selebar halaman -->
        <section class="map-results-panel mt-6 rounded-3xl border border-soft surface p-5 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="eyebrow">Hasil filter</p>
                    <h2 class="font-display mt-1 text-xl">Fauna dengan bukti observasi</h2>
                </div>
                <span class="pill text-xs" data-map-count>0</span>
            </div>
            <p class="mt-2 text-xs leading-5 text-muted">Pilih provinsi pada peta atau filter untuk melihat fauna, foto, status konservasi, dan habitat yang tercatat. Klik fauna untuk membuka detail.</p>
            <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3" data-map-results aria-live="polite"></div>
        </section>
    </section>
@endsection