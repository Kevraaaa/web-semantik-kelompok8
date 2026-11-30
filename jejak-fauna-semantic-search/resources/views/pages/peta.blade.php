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
                <p class="mt-3 max-w-2xl text-sm leading-6 text-muted">Marker fauna hanya ditampilkan jika koordinat valid tersedia. Garis provinsi adalah batas administrasi, bukan wilayah sebaran; polygon persebaran spesifik per spesies belum tersedia dari sumber terverifikasi.</p>
            </div>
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
                    <span class="map-provider-chip shrink-0">⌖ Leaflet</span>
                </div>
                <div class="map-canvas-wrapper relative">
                    <div class="map-canvas rounded-2xl" data-map aria-label="Peta interaktif Pulau Kalimantan"></div>
                </div>
            </div>
        </div>

        <!-- Aside panel: filter, legenda, statistik -->
        <aside class="map-aside grid content-start gap-4">
            <div class="map-info-card rounded-2xl border border-soft surface p-5">
                <h2 class="font-display text-xl">Filter peta</h2>
                <div class="mt-4 grid gap-3">
                    <div class="field-group">
                        <label class="grid gap-1.5 text-sm font-semibold text-text">Spesies</label>
                        <select class="field text-sm" data-map-filter="slug"><option value="">Semua fauna</option></select>
                    </div>
                    <div class="field-group">
                        <label class="grid gap-1.5 text-sm font-semibold text-text">Status konservasi</label>
                        <select class="field text-sm" data-map-filter="status"><option value="">Semua status</option><option>Kritis (CR)</option><option>Terancam (EN)</option><option>Rentan (VU)</option><option>Hampir Terancam (NT)</option></select>
                    </div>
                    <div class="field-group">
                        <label class="grid gap-1.5 text-sm font-semibold text-text">Habitat</label>
                        <select class="field text-sm" data-map-filter="habitat"><option value="">Semua habitat</option></select>
                    </div>
                    <label class="flex items-center gap-3 border-t border-soft pt-3 text-sm cursor-pointer select-none">
                        <input type="checkbox" class="accent-fresh-grown" data-map-reports checked>
                        <span>Tampilkan laporan warga</span>
                    </label>
                </div>
            </div>

            <div class="map-info-card rounded-2xl border border-soft surface p-5">
                <h2 class="font-display text-xl">Legenda peta</h2>
                <div class="mt-4 grid gap-3 text-xs text-muted">
                    <span class="flex items-center gap-2"><span class="h-3 w-3 rounded-full border border-emerald-200 bg-emerald-700" aria-hidden="true"></span> Marker fauna — koordinat valid</span>
                    <span class="flex items-center gap-2"><span class="w-5 border-t border-dashed border-stone-300" aria-hidden="true"></span> Batas administrasi — bukan wilayah sebaran</span>
                    <span class="flex items-center gap-2"><span class="h-3 w-3 rounded-full border border-cyan-100 bg-slate-500" aria-hidden="true"></span> Marker laporan warga</span>
                    <span>Polygon persebaran spesifik: belum tersedia dari sumber terverifikasi.</span>
                </div>
                <p class="mt-3 text-xs text-muted" data-map-distribution-status role="status">Memeriksa ketersediaan persebaran fauna.</p>
            </div>

            <div class="map-info-card rounded-2xl border border-soft surface p-5">
                <div class="flex items-center justify-between">
                    <h2 class="font-display text-xl">Titik ditemukan</h2>
                    <span class="pill text-xs" data-map-count>0</span>
                </div>
                <div class="mt-3 grid max-h-[240px] gap-2 overflow-y-auto" data-map-results></div>
            </div>
        </aside>
    </div>
</section>
@endsection
