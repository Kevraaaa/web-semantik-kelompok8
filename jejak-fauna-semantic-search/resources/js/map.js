import { getFauna, getFilterOptions, getKalimantanBoundary } from './api.js';

const center = [0.8, 114];
let leafletPromise;

async function loadLeaflet() {
    if (!leafletPromise) {
        leafletPromise = (async () => {
            const module = await import('leaflet');
            const L = module.default;
            window.L = L;
            await import('leaflet.markercluster');
            return L;
        })();
    }
    return leafletPromise;
}

const safe = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));

/**
 * Ikon marker. `count > 0` dipakai saat beberapa fauna berbagi satu koordinat,
 * supaya marker tidak saling menutupi.
 */
function markerIcon(L, { tone = 'fauna', emoji = '•', count = 0 } = {}) {
    const body = count > 1 ? `<b>${count}</b>` : emoji;

    return L.divIcon({
        className: '',
        html: `<span class="map-marker map-marker-${tone}${count > 1 ? ' map-marker-stack' : ''}" aria-hidden="true">${safe(body)}</span>`,
        iconSize: [36, 36],
        iconAnchor: [18, 18],
        popupAnchor: [0, -18],
    });
}

function mapOptions(L, node, zoom = 5) {
    // Batasi pandangan di sekitar Kalimantan agar peta tidak melenceng ke
    // belahan dunia lain saat digeser.
    const map = L.map(node, {
        scrollWheelZoom: false,
        zoomControl: true,
        maxBounds: [[-6, 106], [9, 122]],
        maxBoundsViscosity: 0.7,
        minZoom: 4,
    }).setView(center, zoom);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19,
    }).addTo(map);

    // ResizeObserver for container size changes (including mobile orientation changes)
    if ('ResizeObserver' in window) {
        const resizeObserver = new ResizeObserver((entries) => {
            for (const entry of entries) {
                if (entry.contentBoxSize || entry.borderBoxSize) {
                    map.invalidateSize({ pan: false });
                    break;
                }
            }
        });
        resizeObserver.observe(node);
        map.once('unload', () => resizeObserver.disconnect());
    } else {
        const resizeMap = () => map.invalidateSize({ pan: false });
        window.addEventListener('resize', resizeMap, { passive: true });
        map.once('unload', () => window.removeEventListener('resize', resizeMap));
    }

    // Ensure map is sized correctly once Leaflet CSS is fully loaded
    window.setTimeout(() => map.invalidateSize(), 50);

    return map;
}

function toLeafletLatLng(latitude, longitude) {
    const lat = typeof latitude === 'string' && latitude.trim() ? Number(latitude) : latitude;
    const lng = typeof longitude === 'string' && longitude.trim() ? Number(longitude) : longitude;

    if (
        typeof lat !== 'number'
        || typeof lng !== 'number'
        || !Number.isFinite(lat)
        || !Number.isFinite(lng)
        || lat < -90
        || lat > 90
        || lng < -180
        || lng > 180
    ) {
        return null;
    }

    return [lat, lng];
}

const hasCoordinates = (animal) => toLeafletLatLng(animal?.latitude, animal?.longitude) !== null;

const isMissingLabel = (label) => /^data\s+tidak\s+ada$/i.test(String(label ?? '').trim())
    || /^lokasi\s+data\s+tidak\s+ada$/i.test(String(label ?? '').trim());

/** Lokasi persebaran yang benar-benar tercatat di RDF (bukan "data tidak ada"). */
const realLocations = (animal) => (Array.isArray(animal?.lokasi) ? animal.lokasi : [])
    .filter((label) => !isMissingLabel(label));

const observedRegions = (animal) => (Array.isArray(animal?.wilayah_observasi) ? animal.wilayah_observasi : []);

function photoSourceUrl(animal) {
    if (animal?.url_sumber_foto) return animal.url_sumber_foto;

    const match = String(animal?.gambar ?? '').match(/^https?:\/\/commons\.wikimedia\.org\/wiki\/Special:FilePath\/([^?]+)(?:\?.*)?$/i);
    if (!match) return null;

    const filename = decodeURIComponent(match[1]).replace(/_/g, ' ');
    return `https://commons.wikimedia.org/wiki/File:${encodeURIComponent(filename).replace(/%20/g, '_')}`;
}

function photoCreditMarkup(animal) {
    const source = photoSourceUrl(animal);
    const hostname = (() => {
        try {
            return new URL(source).hostname.toLowerCase();
        } catch {
            return '';
        }
    })();
    const sourceName = hostname.includes('wikimedia.org')
        ? 'Wikimedia Commons'
        : hostname.includes('inaturalist')
            ? 'iNaturalist'
            : hostname === 'gbif.org' || hostname.endsWith('.gbif.org')
                ? 'GBIF'
                : hostname.replace(/^www\./, '');
    const attribution = [];

    if (animal.pencipta_foto) {
        attribution.push(`Foto: ${safe(animal.pencipta_foto)}`);
    }

    if (source && sourceName) {
        attribution.push(`<a href="${safe(source)}" target="_blank" rel="noopener noreferrer">${safe(sourceName)}</a>`);
    }

    const license = animal.lisensi_foto
        ? animal.url_lisensi_foto
            ? `<a href="${safe(animal.url_lisensi_foto)}" target="_blank" rel="noopener noreferrer">${safe(animal.lisensi_foto)}</a>`
            : safe(animal.lisensi_foto)
        : '';

    if (license) {
        attribution.push(license);
    }

    return attribution.length ? `<div class="map-photo-credit">${attribution.join(' · ')}</div>` : '';
}

const photoMarkup = (animal) => {
    const hasPhoto = typeof animal.gambar === 'string' && !animal.gambar.includes('fauna-placeholder');

    if (!hasPhoto) {
        return `<span class="map-popup-fallback" aria-hidden="true">${safe(animal.ikon || '🌿')}</span>`;
    }

    // Bila foto Commons gagal dimuat, app.js menggantinya dengan ilustrasi
    // placeholder fauna agar popup tidak menampilkan gambar rusak.
    return `<img class="map-popup-photo" src="${safe(animal.gambar)}" alt="Foto ${safe(animal.nama)}" data-fauna-image referrerpolicy="no-referrer" loading="lazy" decoding="async">`;
};

function popupMarkup(animal) {
    const scientificName = animal.nama_ilmiah || 'Nama ilmiah belum tercatat';
    const status = animal.status_iucn || 'Status konservasi belum tercatat';
    const habitat = (animal.habitat || []).join(', ') || 'Habitat belum tercatat';
    const locations = realLocations(animal);
    const provinces = observedRegions(animal);

    return `<div class="map-popup">
        ${photoMarkup(animal)}
        ${photoCreditMarkup(animal)}
        <div class="map-popup-body">
            <strong class="map-popup-title">${safe(animal.nama)}</strong>
            <em class="map-popup-scientific">${safe(scientificName)}</em>
            <dl class="map-popup-facts">
                <dt>Status</dt><dd>${safe(status)}</dd>
                <dt>Habitat</dt><dd>${safe(habitat)}</dd>
                <dt>Provinsi observasi</dt><dd>${safe(provinces.length ? provinces.join(', ') : 'Belum ada rekaman teragregasi')}</dd>
                <dt>Lokasi umum</dt><dd>${safe(locations.length ? locations.join(', ') : 'Belum tercatat di dataset')}</dd>
            </dl>
            <a class="map-popup-link" href="/eksplorasi/${encodeURIComponent(animal.slug)}">Lihat detail →</a>
        </div>
    </div>`;
}

/** Kelompokkan fauna yang koordinatnya sama agar marker tidak saling menutupi. */
function groupByCoordinate(animals) {
    const groups = new Map();

    animals.forEach((animal) => {
        const latLng = toLeafletLatLng(animal.latitude, animal.longitude);
        if (!latLng) return;

        const key = `${latLng[0].toFixed(5)},${latLng[1].toFixed(5)}`;
        if (!groups.has(key)) {
            groups.set(key, { latLng, animals: [] });
        }
        groups.get(key).animals.push(animal);
    });

    return [...groups.values()];
}

async function setupMainMap(node) {
    const L = await loadLeaflet();
    const map = mapOptions(L, node, 5);
    const cluster = L.markerClusterGroup({ showCoverageOnHover: false, maxClusterRadius: 48 });
    const results = document.querySelector('[data-map-results]');
    const count = document.querySelector('[data-map-count]');
    const distributionStatus = document.querySelector('[data-map-distribution-status]');
    const controls = [...document.querySelectorAll('[data-map-filter]')];
    const provinceSelect = document.querySelector('[data-map-filter="provinsi"]');
    let paintRequestId = 0;
    let provinceBoundaryLayer = null;
    let provinceCounts = new Map();

    const boundaryPromise = getKalimantanBoundary()
        .then((boundary) => {
            provinceBoundaryLayer = L.geoJSON(boundary, {
                style: { color: '#d4d7c7', weight: 1, fillOpacity: 0, dashArray: '4 5' },
                onEachFeature: (feature, layer) => {
                    const province = feature.properties?.name;
                    if (!province) return;

                    layer.bindTooltip(province);
                    layer.on('click', () => {
                        if (!provinceSelect) return;
                        provinceSelect.value = provinceSelect.value === province ? '' : province;
                        paint();
                    });
                },
            }).addTo(map);
            provinceBoundaryLayer.bringToBack();
            map.attributionControl.addAttribution(
                'Batas: <a href="https://www.geoboundaries.org/api/current/gbOpen/IDN/ADM1/">geoBoundaries IDN ADM1</a> · <a href="https://opendatacommons.org/licenses/odbl/1-0/">ODbL 1.0</a>',
            );

            // Bingkai tampilan: garis besar Pulau Kalimantan dari batas administrasi
            // itu sendiri (bukan koordinat fauna, bukan titik karangan), agar peta
            // langsung fokus ke Kalimantan tanpa memotong pulau.
            const bounds = provinceBoundaryLayer.getBounds();
            if (bounds.isValid()) {
                map.fitBounds(bounds, { padding: [12, 12] });
            }

            return true;
        })
        .catch((error) => {
            console.error(error);
            return false;
        });

    const readFilters = () => Object.fromEntries(
        controls.map((input) => [input.dataset.mapFilter, input.value]).filter(([, value]) => value),
    );

    const renderResultList = (animals) => {
        if (!animals.length) {
            results.innerHTML = '<p class="py-5 text-xs text-muted">Belum ada fauna dengan bukti observasi teragregasi yang cocok dengan filter ini.</p>';
            return;
        }

        results.innerHTML = animals.map((animal, index) => {
            const habitat = (animal.habitat || []).slice(0, 2).join(' · ') || 'Habitat belum tercatat';
            const image = typeof animal.gambar === 'string' && !animal.gambar.includes('fauna-placeholder')
                ? `<img class="map-result-photo size-14 shrink-0 rounded-lg object-cover" src="${safe(animal.gambar)}" alt="" data-fauna-image referrerpolicy="no-referrer" loading="lazy" decoding="async">`
                : `<span class="map-result-dot map-result-photo-fallback">${safe(animal.ikon || '🌿')}</span>`;
            const source = photoSourceUrl(animal);
            const hostname = (() => {
                try {
                    return new URL(source).hostname.toLowerCase();
                } catch {
                    return '';
                }
            })();
            const sourceName = hostname.includes('wikimedia.org')
                ? 'Wikimedia Commons'
                : hostname.includes('inaturalist')
                    ? 'iNaturalist'
                    : hostname === 'gbif.org' || hostname.endsWith('.gbif.org')
                        ? 'GBIF'
                        : hostname.replace(/^www\./, '');
            const credit = animal.pencipta_foto || animal.lisensi_foto || sourceName
                ? `<span class="mt-1 block truncate text-[.62rem] text-muted">${animal.pencipta_foto ? `Foto: ${safe(animal.pencipta_foto)} · ` : ''}${sourceName ? safe(sourceName) : ''}${animal.lisensi_foto ? ` · ${safe(animal.lisensi_foto)}` : ''}</span>`
                : '';
            return `<button type="button" class="map-result" data-map-item="${index}">
                ${image}
                <span class="min-w-0 flex-1 text-left">
                    <strong class="block truncate text-xs">${safe(animal.nama)}</strong>
                    <em class="mt-1 block truncate text-[.65rem] text-muted">${safe(animal.nama_ilmiah || '')}</em>
                    <span class="mt-1 block truncate text-[.65rem] text-muted">Status: ${safe(animal.status_iucn || 'Belum tercatat')}</span>
                    <span class="mt-1 block truncate text-[.65rem] text-muted">Habitat: ${safe(habitat)}</span>
                    ${credit}
                </span>
                <span class="text-fresh-grown" aria-hidden="true">→</span>
            </button>`;
        }).join('');

        results.querySelectorAll('[data-map-item]').forEach((button) => {
            button.addEventListener('click', () => {
                const animal = animals[Number(button.dataset.mapItem)];
                const latLng = toLeafletLatLng(animal.latitude, animal.longitude);

                if (latLng) {
                    map.flyTo(latLng, 8, { duration: .6 });
                    const marker = cluster.getLayers().find((layer) => layer.options?.jfSlug === animal.slug);
                    marker?.openPopup();
                    return;
                }

                // Tanpa koordinat valid tidak ada marker yang bisa dibuka —
                // arahkan ke halaman detail, jangan mengarang titik di peta.
                window.location.href = `/eksplorasi/${encodeURIComponent(animal.slug)}`;
            });
        });
    };

    const paint = async () => {
        const requestId = ++paintRequestId;
        const filters = readFilters();
        cluster.clearLayers();
        results.innerHTML = '<p class="py-5 text-xs text-muted">Memuat fauna…</p>';

        try {
            const [animals, boundaryLoaded] = await Promise.all([
                getFauna({
                    status: filters.status ? [filters.status] : undefined,
                    habitat: filters.habitat ? [filters.habitat] : undefined,
                    kelompok: filters.kelompok ? [filters.kelompok] : undefined,
                }),
                boundaryPromise,
            ]);
            if (requestId !== paintRequestId) return;

            const withObservationData = animals.filter((animal) => observedRegions(animal).length > 0);
            const visible = withObservationData.filter((animal) => (
                (!filters.slug || animal.slug === filters.slug)
                && (!filters.provinsi || observedRegions(animal).includes(filters.provinsi))
            ));
            const withCoords = visible.filter(hasCoordinates);
            provinceCounts = new Map();
            visible.forEach((animal) => {
                observedRegions(animal).forEach((province) => {
                    provinceCounts.set(province, (provinceCounts.get(province) || 0) + 1);
                });
            });
            provinceBoundaryLayer?.setStyle((feature) => {
                const province = feature.properties?.name;
                const observedCount = provinceCounts.get(province) || 0;
                const selected = province === filters.provinsi;
                return {
                    color: selected ? '#e5c777' : observedCount ? '#91a868' : '#d4d7c7',
                    weight: selected ? 2.5 : 1,
                    fillColor: selected ? '#829b4e' : '#748b52',
                    fillOpacity: selected ? 0.48 : observedCount ? 0.25 : 0,
                    dashArray: observedCount ? null : '4 5',
                };
            });
            provinceBoundaryLayer?.eachLayer((layer) => {
                const province = layer.feature?.properties?.name;
                const observedCount = provinceCounts.get(province) || 0;
                layer.unbindTooltip();
                layer.bindTooltip(`${province}: ${observedCount} fauna dengan observasi`);
            });

            groupByCoordinate(withCoords).forEach(({ latLng, animals: group }) => {
                const [first] = group;
                const marker = L.marker(latLng, {
                    icon: markerIcon(L, { emoji: first.ikon || '🌿', count: group.length }),
                    title: group.map((animal) => animal.nama).join(', '),
                });
                marker.options.jfSlug = first.slug;

                marker.bindPopup(
                    group.length > 1
                        ? `<div class="map-popup-stack">${group.map(popupMarkup).join('')}</div>`
                        : popupMarkup(first),
                    { maxWidth: 320 },
                );
                marker.addTo(cluster);
            });

            if (withCoords.length) {
                map.addLayer(cluster);
                map.fitBounds(
                    L.latLngBounds(withCoords.map((animal) => toLeafletLatLng(animal.latitude, animal.longitude))),
                    { maxZoom: 8, padding: [24, 24] },
                );
            }

            count.textContent = filters.provinsi
                ? `${visible.length} fauna · ${filters.provinsi}`
                : `${visible.length} fauna · bukti provinsi`;
            renderResultList(visible);

            if (distributionStatus) {
                if (visible.length) {
                    const provinceCount = new Set(visible.flatMap(observedRegions)).size;
                    distributionStatus.textContent = `${visible.length} fauna memiliki catatan GBIF yang teragregasi pada ${provinceCount} provinsi. Area diarsir menunjukkan observasi, bukan seluruh rentang sebaran spesies; koordinat rinci tidak dipublikasikan.`;
                } else {
                    distributionStatus.textContent = boundaryLoaded
                        ? 'Tidak ada catatan observasi provinsi yang cocok dengan filter saat ini.'
                        : 'Batas administrasi tidak dapat dimuat; data observasi provinsi belum dapat dipetakan.';
                }
            }
        } catch (error) {
            if (requestId !== paintRequestId) return;
            console.error(error);
            results.innerHTML = '<p class="text-xs text-rose-200">Data persebaran belum dapat dimuat. Periksa koneksi lalu coba lagi.</p>';
            if (distributionStatus) {
                distributionStatus.textContent = 'Data persebaran belum dapat dimuat.';
            }
        }
    };

    // Isi opsi filter dari dataset (bukan daftar hardcoded).
    const [allFauna, filterOptions] = await Promise.all([getFauna(), getFilterOptions()]);
    const mappedFauna = allFauna.filter((animal) => observedRegions(animal).length > 0);
    const slugSelect = document.querySelector('[data-map-filter="slug"]');
    const groupSelect = document.querySelector('[data-map-filter="kelompok"]');
    const statusSelect = document.querySelector('[data-map-filter="status"]');
    const habitatSelect = document.querySelector('[data-map-filter="habitat"]');

    slugSelect?.add(new Option('Semua fauna', ''));
    mappedFauna
        .slice()
        .sort((a, b) => a.nama.localeCompare(b.nama, 'id'))
        .forEach((animal) => {
            slugSelect?.add(new Option(animal.nama, animal.slug));
        });

    Object.values(filterOptions.status || {}).forEach((label) => statusSelect?.add(new Option(label, label)));
    Object.values(filterOptions.habitat || {}).forEach((label) => habitatSelect?.add(new Option(label, label)));
    (filterOptions.kelompok || []).forEach((group) => groupSelect?.add(new Option(group, group)));
    [...new Set(mappedFauna.flatMap(observedRegions))]
        .sort((a, b) => a.localeCompare(b, 'id'))
        .forEach((province) => provinceSelect?.add(new Option(province, province)));

    controls.forEach((control) => control.addEventListener('change', paint));
    document.querySelector('[data-map-reset]')?.addEventListener('click', () => {
        controls.forEach((control) => { control.value = ''; });
        paint();
    });
    await paint();

    // Invalidate size after render so Leaflet recalculates bounds on mobile / orientation change
    window.setTimeout(() => map.invalidateSize({ pan: false }), 100);
    window.setTimeout(() => map.invalidateSize({ pan: false }), 300);
}

async function setupSimpleMap(node, slug = '', picker = false) {
    const L = await loadLeaflet();
    const map = mapOptions(L, node, slug ? 6 : 5);

    if (!picker) {
        const group = L.markerClusterGroup({ showCoverageOnHover: false });
        const animals = slug
            ? await getFauna({ query: '' }).then((items) => items.filter((animal) => animal.slug === slug))
            : await getFauna();
        const withCoords = animals.filter(hasCoordinates);

        groupByCoordinate(withCoords).forEach(({ latLng, animals: members }) => {
            const [first] = members;
            const marker = L.marker(latLng, { icon: markerIcon(L, { emoji: first.ikon || '🌿', count: members.length }) });
            marker.bindPopup(members.map(popupMarkup).join(''), { maxWidth: 320 });
            marker.addTo(group);
        });

        if (withCoords.length) {
            map.addLayer(group);
            map.fitBounds(
                L.latLngBounds(withCoords.map((animal) => toLeafletLatLng(animal.latitude, animal.longitude))),
                { maxZoom: 8, padding: [24, 24] },
            );
        } else {
            const observedProvinces = [...new Set(animals.flatMap(observedRegions))];
            const note = observedProvinces.length
                ? `Catatan observasi hanya tersedia dalam agregat tingkat provinsi: ${observedProvinces.join(', ')}. Koordinat rinci tidak dipublikasikan.`
                : 'Belum ada catatan koordinat atau observasi tingkat provinsi yang dapat ditampilkan.';
            node.insertAdjacentHTML(
                'beforeend',
                `<p class="map-inline-note">${safe(note)}</p>`,
            );
        }
    }

    if (picker) {
        let selection;
        map.on('click', (event) => {
            if (selection) map.removeLayer(selection);
            selection = L.marker(event.latlng).addTo(map);
            const lat = document.querySelector('[data-lat]');
            const lng = document.querySelector('[data-lng]');
            if (lat && lng) {
                lat.value = event.latlng.lat.toFixed(6);
                lng.value = event.latlng.lng.toFixed(6);
            }
        });
    }

    window.setTimeout(() => map.invalidateSize(), 150);
    return map;
}

async function boot() {
    try {
        const main = document.querySelector('[data-map]');
        if (main) await setupMainMap(main);
        for (const node of document.querySelectorAll('[data-mini-map]')) await setupSimpleMap(node);
        const picker = document.querySelector('[data-picker-map]');
        if (picker) await setupSimpleMap(picker, '', true);
    } catch (error) {
        console.error(error);
        document.querySelectorAll('[data-map], [data-mini-map], [data-detail-map], [data-picker-map]').forEach((node) => {
            node.insertAdjacentHTML('beforeend', '<p class="p-4 text-xs text-rose-200">Peta belum dapat dimuat. Periksa koneksi peta dan coba lagi.</p>');
        });
    }
}

boot();

document.addEventListener('jf:results-rendered', () => {
    const detailMap = document.querySelector('[data-detail-map]');
    if (detailMap && detailMap.dataset.mapSlug && !detailMap.dataset.ready) {
        detailMap.dataset.ready = 'true';
        setupSimpleMap(detailMap, detailMap.dataset.mapSlug || '').catch((error) => console.error(error));
    }
});

document.addEventListener('jf:admin-map-ready', async () => {
    const node = document.querySelector('[data-admin-map]');
    if (!node || node.dataset.ready) return;
    node.dataset.ready = 'true';
    try {
        const L = await loadLeaflet();
        const map = mapOptions(L, node, 8);
        const latLng = toLeafletLatLng(node.dataset.lat, node.dataset.lng);
        if (!latLng) {
            node.innerHTML = '<p class="p-3 text-xs text-rose-200">Koordinat lokasi laporan tidak valid.</p>';
            return;
        }
        L.marker(latLng, { icon: markerIcon(L, { tone: 'report', emoji: '⌖' }) }).addTo(map);
        map.setView(latLng, 8);
        window.setTimeout(() => map.invalidateSize(), 100);
    } catch (error) {
        console.error(error);
        node.innerHTML = '<p class="p-3 text-xs text-rose-200">Peta lokasi laporan tidak tersedia.</p>';
    }
});
