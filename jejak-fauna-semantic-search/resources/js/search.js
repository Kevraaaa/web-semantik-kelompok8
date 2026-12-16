import { cariSemantik, getFauna, getFaunaDetail, getFaunaPage, getFilterOptions, getRekomendasi } from './api.js';

const escapeHtml = (value = '') => String(value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
}[char]));

function commonsFilePageUrl(imageUrl) {
    const prefix = 'https://commons.wikimedia.org/wiki/Special:FilePath/';
    if (imageUrl.startsWith(prefix)) {
        const filename = decodeURIComponent(imageUrl.slice(prefix.length).split('?')[0]);
        const pageTitle = encodeURIComponent(`File:${filename}`)
            .replace('%3A', ':')
            .replace(/%20/g, '_');

        return `https://commons.wikimedia.org/wiki/${pageTitle}`;
    }

    return null;
}

function faunaPhotoAttributionMarkup(animal, className = '') {
    const source = animal.url_sumber_foto || commonsFilePageUrl(animal.gambar);
    if (!source) return '';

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
        attribution.push(`Foto: ${escapeHtml(animal.pencipta_foto)}`);
    }

    if (sourceName) {
        attribution.push(`<a href="${escapeHtml(source)}" target="_blank" rel="noopener noreferrer">${escapeHtml(sourceName)}</a>`);
    }

    const license = animal.lisensi_foto
        ? animal.url_lisensi_foto
            ? `<a href="${escapeHtml(animal.url_lisensi_foto)}" target="_blank" rel="noopener noreferrer">${escapeHtml(animal.lisensi_foto)}</a>`
            : escapeHtml(animal.lisensi_foto)
        : '';

    if (license) {
        attribution.push(license);
    }

    return attribution.length ? `<p class="${className}">${attribution.join(' · ')}</p>` : '';
}

// Ikon per jenis fauna, selaras dengan komponen Blade <x-fauna-icon>.
const FAUNA_ICONS = {
    burung: '<path d="M4.5 14.5c0-3.6 3.2-6.5 7.2-6.5 1 0 1.6-.4 2.1-1.2l1.3-2 1.4 2.4 2 .3-1.3 2 .3 1.9c-1 3.3-3.8 5.3-7.3 5.3H4.5"/><path d="M8.4 13.7 4 16.2l1 2 2.6-.6"/><circle cx="17.4" cy="9.4" r=".5" fill="currentColor"/>',
    reptil: '<path d="M3 10.5c2.4-1 4.2-.6 5.6.9 1.5 1.7 3.3 2.2 5.2 1.6"/><path d="M13.8 13c1.6-.5 3.4-.4 5.4.6l2.1 1.1-2.6.4-2.4 1.3"/><path d="M6.5 12.2 4.3 15m3.4-1.1L6 16.4m4.1-2.9L9.4 16.8"/><circle cx="19.2" cy="6.4" r="2.3"/><circle cx="18.4" cy="6" r=".5" fill="currentColor"/>',
    amfibi: '<ellipse cx="12" cy="14.5" rx="7" ry="4.6"/><circle cx="8.2" cy="10.6" r="1.7"/><circle cx="15.8" cy="10.6" r="1.7"/><circle cx="8.2" cy="10.4" r=".45" fill="currentColor"/><circle cx="15.8" cy="10.4" r=".45" fill="currentColor"/><path d="M4.6 16.6 2 14.6m17.4 2 2.6-2"/>',
    ikan: '<path d="M15.5 12c-1.8-3.1-4.4-4.7-7.6-4.7-1.7 0-3.2.5-4.4 1.6 1 1.4 1 4.8 0 6.2 1.2 1.1 2.7 1.6 4.4 1.6 3.2 0 5.8-1.6 7.6-4.7Z"/><path d="M15.5 12c1.6.2 3-.3 4.2-1.7.9 1.1.9 2.3 0 3.4-1.2-1.4-2.6-1.9-4.2-1.7Z"/><circle cx="7.4" cy="10.8" r=".6" fill="currentColor"/>',
    primata: '<circle cx="6.3" cy="8.4" r="2.3"/><circle cx="17.7" cy="8.4" r="2.3"/><circle cx="12" cy="13.4" r="5.4"/><path d="M10.2 11.6c.4-.6 1-.9 1.8-.9s1.4.3 1.8.9"/><circle cx="9.8" cy="13.6" r=".55" fill="currentColor"/><circle cx="14.2" cy="13.6" r=".55" fill="currentColor"/><path d="M9.6 17.4c.8-.9 1.6-1.3 2.4-1.3s1.6.4 2.4 1.3"/>',
    mamalia: '<ellipse cx="10" cy="17.2" rx="2.1" ry="2.6"/><ellipse cx="5.9" cy="12.6" rx="2" ry="2.4"/><ellipse cx="8.5" cy="8.2" rx="1.9" ry="2.3"/><ellipse cx="13.7" cy="8.2" rx="1.9" ry="2.3"/><ellipse cx="16.3" cy="12.6" rx="2" ry="2.4"/><ellipse cx="10" cy="13.4" rx="2.9" ry="2.5"/>',
    serangga: '<ellipse cx="12" cy="14" rx="1.7" ry="4.6"/><circle cx="12" cy="7.6" r="2"/><path d="M10.6 13c-2.6-.6-4.4-2.4-4.9-5 2.4.2 4.2 1.6 4.9 3.6m2.8 1.4c2.6-.6 4.4-2.4 4.9-5-2.4.2-4.2 1.6-4.9 3.6"/><path d="M10.7 16.6c-2.2.4-3.8 1.6-4.4 3.2 2.2-.1 3.8-1 4.6-2.5m2.4-.7c2.2.4 3.8 1.6 4.4 3.2-2.2-.1-3.8-1-4.6-2.5"/><path d="M11 6.2 9.6 4.4M13 6.2l1.4-1.8"/>',
    moluska: '<path d="M12 4.2c4.3 0 7.4 3.4 7.4 7.4S16.3 19 12 19s-7.4-3.4-7.4-7.4S7.7 4.2 12 4.2Z"/><path d="M12 7.2c2.6 0 4.4 2 4.4 4.4S14.6 16 12 16s-4.4-2-4.4-4.4S9.4 7.2 12 7.2Z"/><path d="M3.6 19.6h16.8a2 2 0 0 0-2-2H5.6a2 2 0 0 0-2 2Z"/>',
    krustasea: '<ellipse cx="12" cy="13.4" rx="4.6" ry="3.8"/><path d="M7.6 11.6C5.6 10 4.4 8 4.6 5.8c2 .4 3.6 1.8 4.4 3.8m7.4 2c2-1.6 3.2-3.6 3-5.8-2 .4-3.6 1.8-4.4 3.8"/><path d="M9.2 17.2 7 20.2m7.8-3 2.2 3"/><circle cx="10.2" cy="12.4" r=".55" fill="currentColor"/><circle cx="13.8" cy="12.4" r=".55" fill="currentColor"/>',
};

function faunaIconMarkup(animal, extraClass = '') {
    const jenis = animal.iconJenis || 'mamalia';
    const className = ['fauna-icon', extraClass].filter(Boolean).join(' ');

    return `<span class="${className}" data-icon="${escapeHtml(jenis)}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false">${FAUNA_ICONS[jenis] || FAUNA_ICONS.mamalia}</svg></span>`;
}

// Foto fauna: index masih membawa URL http://commons.wikimedia.org, namun browser
// memblokir skema itu dan Wikimedia menolak hotlink ber-Referer lokal. Jadi foto
// dimuat tanpa referrer, lalu diperbaiki menjadi https + lebar optimal.
function faunaPhotoMarkup(animal, { className = '', alt = '', placeholderClass = '', sizes = 'loading="lazy"' } = {}) {
    const hasPhoto = !String(animal.gambar).includes('fauna-placeholder');

    // data-persist-placeholder: foto tetap tersembunyi sampai benar-benar termuat
    // (ikon fauna jadi latar), lalu app.js menghapus penanda ini saat gambar siap.
    return `<img class="${className}" src="${escapeHtml(animal.gambar)}" alt="${escapeHtml(alt)}" data-fauna-image ${hasPhoto ? 'data-persist-placeholder' : 'data-placeholder'} referrerpolicy="no-referrer" ${sizes} decoding="async">${faunaIconPlaceholderMarkup(animal, placeholderClass)}`;
}

// Ikon fauna di belakang foto: tampil selama foto belum termuat, hilang setelah foto tampil.
function faunaIconPlaceholderMarkup(animal, extraClass = '') {
    const className = ['fauna-visual-placeholder', extraClass].filter(Boolean).join(' ');

    return `<span class="${className}" aria-hidden="true">${faunaIconMarkup(animal)}</span>`;
}

function cardMarkup(animal, semanticReasons = []) {
    const habitat = animal.habitat?.slice(0, 2).join(' · ') || 'Habitat belum tercatat';
    return `<article class="fauna-card group overflow-hidden rounded-2xl border border-soft surface card-hover cursor-pointer" data-fauna-card data-slug="${escapeHtml(animal.slug)}" tabindex="0" aria-label="Buka detail ${escapeHtml(animal.nama)}">
        <div class="fauna-visual relative h-52">
            ${faunaPhotoMarkup(animal, { className: 'absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105', alt: `Foto ${animal.nama}` })}
            ${faunaPhotoAttributionMarkup(animal, 'absolute inset-x-4 bottom-14 z-10 truncate rounded bg-black/60 px-2 py-1 text-[.62rem] text-white/90 backdrop-blur')}
            <div class="absolute inset-x-4 bottom-4 z-10 flex items-end justify-between gap-3"><p class="fauna-badge">${escapeHtml(animal.kelompok)}</p><button type="button" class="grid size-9 place-items-center rounded-full border border-white/20 bg-black/25 text-lg text-white backdrop-blur transition hover:border-rose-300/50 hover:text-rose-200" data-favorite="${escapeHtml(animal.slug)}" aria-label="Tambahkan ${escapeHtml(animal.nama)} ke favorit" aria-pressed="false">♡</button></div>
        </div>
        <div class="p-5">
            <div class="flex items-center gap-3">${faunaIconMarkup(animal)}<div class="min-w-0"><h3 class="font-display text-xl leading-tight">${escapeHtml(animal.nama)}</h3><p class="mt-1 text-xs italic text-muted">${escapeHtml(animal.nama_ilmiah)}</p></div></div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2"><span class="conservation-chip">${escapeHtml(animal.status_iucn || 'Status konservasi belum tercatat')}</span><span class="text-[.68rem] text-muted">${escapeHtml(habitat)}</span></div>
            ${semanticReasons.length ? `<div class="semantic-reasons mt-4 rounded-xl border border-azul-petroleo/25 bg-azul-petroleo/10 p-3"><p class="semantic-reasons-title text-[.65rem] font-semibold uppercase tracking-wide">Alasan kecocokan</p><ul class="mt-2 grid gap-1 text-xs text-muted">${semanticReasons.map((reason) => `<li>• ${escapeHtml(reason)}</li>`).join('')}</ul></div>` : ''}
        </div>
    </article>`;
}

// Navigasi ke halaman detail saat seluruh area card fauna diklik.
function faunaCardUrl(card) {
    const slug = card?.dataset.slug;
    return slug ? `/eksplorasi/${encodeURIComponent(slug)}` : null;
}

function openFaunaCard(card) {
    const url = faunaCardUrl(card);
    if (url) location.href = url;
}

// Elemen di dalam card yang harus mempertahankan perilaku klik aslinya
// dan tidak boleh memicu navigasi ke halaman detail.
const INTERACTIVE_SELECTOR = '[data-favorite], a, button';

document.addEventListener('click', (event) => {
    if (event.target.closest(INTERACTIVE_SELECTOR)) return;
    openFaunaCard(event.target.closest('[data-fauna-card]'));
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    if (event.target.closest(INTERACTIVE_SELECTOR)) return;
    const card = event.target.closest('[data-fauna-card]');
    if (!card) return;
    event.preventDefault();
    openFaunaCard(card);
});

async function setupDiscovery() {
    const resultGrid = document.querySelector('[data-fauna-results]');
    if (!resultGrid) {
        return;
    }

    const queryInput = document.querySelector('[data-search-input]');
    const semanticToggle = document.querySelector('[data-semantic-toggle]');
    const semanticHelp = document.querySelector('[data-semantic-help]');
    const semanticStatus = document.querySelector('[data-semantic-status]');
    const resultCount = document.querySelector('[data-result-count]');
    const emptyState = document.querySelector('[data-fauna-empty]');
    const errorState = document.querySelector('[data-fauna-error]');
    const activeFilters = document.querySelector('[data-active-filters]');
    const loadMore = document.querySelector('[data-fauna-load-more]');
    const sidebar = document.querySelector('#filter-fauna');
    const drawer = document.querySelector('[data-filter-drawer]');
    const drawerContent = drawer?.querySelector('[data-filter-drawer-content]');
    const pageSize = 12;
    let page = 1;
    let semanticResults = null;
    let renderSequence = 0;

    const entriesFor = (options) => Array.isArray(options)
        ? options.map((value) => [value, value])
        : Object.entries(options || {});

    const renderOptions = (options) => {
        for (const key of ['status', 'habitat']) {
            const container = sidebar.querySelector(`[data-filter-options="${key}"]`);
            container.innerHTML = entriesFor(options[key]).map(([value, label]) => `<label class="flex items-center gap-2"><input class="accent-fresh-grown" type="checkbox" name="${key}" value="${escapeHtml(value)}"><span>${escapeHtml(label)}</span></label>`).join('');
        }

        for (const key of ['makanan', 'kelompok', 'famili', 'ancaman']) {
            const select = sidebar.querySelector(`[data-filter-select="${key}"]`);
            const defaultLabel = select.options[0].textContent;
            select.innerHTML = `<option value="">${escapeHtml(defaultLabel)}</option>${entriesFor(options[key]).map(([value, label]) => `<option value="${escapeHtml(value)}">${escapeHtml(label)}</option>`).join('')}`;
        }
    };

    const selectedFilters = () => {
        const selected = (name) => [...new Set([...sidebar.querySelectorAll(`[name="${name}"]:checked`)].map((input) => input.value))];
        const selects = Object.fromEntries([...sidebar.querySelectorAll('[data-filter-select]')].map((select) => [select.dataset.filterSelect, select.value]));

        return {
            status: selected('status'),
            habitat: selected('habitat'),
            ...Object.fromEntries(Object.entries(selects).map(([key, value]) => [key, value ? [value] : []])),
        };
    };

    const selectedLabels = () => [
        ...[...sidebar.querySelectorAll('input[type="checkbox"]:checked')].map((input) => input.closest('label').textContent.trim()),
        ...[...sidebar.querySelectorAll('[data-filter-select]')].filter((select) => select.value).map((select) => select.options[select.selectedIndex].textContent),
    ];

    const originalFilter = (input) => input.dataset.filterSelect
        ? sidebar.querySelector(`[data-filter-select="${input.dataset.filterSelect}"]`)
        : [...sidebar.querySelectorAll(`input[name="${input.name}"]`)].find((item) => item.value === input.value);

    const setupFilterDrawer = () => {
        if (!drawerContent || !sidebar) {
            return;
        }

        drawerContent.replaceChildren(sidebar.querySelector('[data-filter-panel]').cloneNode(true));
        drawerContent.querySelectorAll('input, select').forEach((input) => {
            input.addEventListener('change', () => {
                const original = originalFilter(input);
                if (original) {
                    if (input.type === 'checkbox') {
                        original.checked = input.checked;
                    } else {
                        original.value = input.value;
                    }
                    original.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        });
    };

    const syncFilterDrawer = () => {
        drawerContent?.querySelectorAll('input, select').forEach((input) => {
            const original = originalFilter(input);
            if (original) {
                if (input.type === 'checkbox') {
                    input.checked = original.checked;
                } else {
                    input.value = original.value;
                }
            }
        });
    };

    try {
        renderOptions(await getFilterOptions());
        setupFilterDrawer();
    } catch (error) {
        console.error(error);
        resultGrid.innerHTML = '';
        errorState.classList.remove('hidden');
        resultCount.textContent = 'Filter fauna tidak tersedia';
        return;
    }

    const render = async (append = false) => {
        const requestId = ++renderSequence;
        const filters = selectedFilters();
        const query = queryInput.value.trim();
        const semantic = semanticToggle.checked && query;
        const targetPage = append ? page + 1 : 1;

        if (!append) {
            page = 1;
            semanticResults = null;
            resultGrid.innerHTML = Array.from({ length: 6 }, () => '<div class="skeleton h-80 rounded-2xl" aria-hidden="true"></div>').join('');
            emptyState.classList.add('hidden');
            errorState.classList.add('hidden');
            loadMore.classList.add('hidden');
        }
        loadMore.disabled = true;
        activeFilters.innerHTML = selectedLabels()
            .map((item) => `<span class="pill text-xs">${escapeHtml(item)} <span aria-hidden="true">×</span></span>`).join('');

        try {
            let results;
            let total;
            if (semantic) {
                if (!semanticResults) {
                    const [matches, filteredFauna] = await Promise.all([cariSemantik(query), getFauna(filters)]);
                    if (requestId !== renderSequence) {
                        return;
                    }
                    const allowed = new Set(filteredFauna.map((item) => item.slug));
                    semanticResults = matches.filter((item) => allowed.has(item.fauna.slug));
                }

                total = semanticResults.length;
                results = semanticResults.slice((targetPage - 1) * pageSize, targetPage * pageSize);
            } else {
                const response = await getFaunaPage({
                    ...filters,
                    query,
                    page: targetPage,
                    per_page: pageSize,
                });
                if (requestId !== renderSequence) {
                    return;
                }
                results = response.data;
                total = response.meta.total;
            }

            if (requestId !== renderSequence) {
                return;
            }

            page = targetPage;
            const markup = results.map((item) => semantic
                ? cardMarkup(item.fauna, item.alasan_kecocokan)
                : cardMarkup(item)).join('');
            if (append) {
                resultGrid.insertAdjacentHTML('beforeend', markup);
            } else {
                resultGrid.innerHTML = markup;
            }
            resultCount.textContent = `${total} fauna ditemukan${semantic ? ' · diurutkan menurut kecocokan semantik' : ''}`;
            emptyState.classList.toggle('hidden', total > 0);
            resultGrid.classList.toggle('hidden', results.length === 0 && !append);
            loadMore.classList.toggle('hidden', page * pageSize >= total);
            loadMore.disabled = false;
            document.dispatchEvent(new CustomEvent('jf:results-rendered'));
        } catch (error) {
            if (requestId !== renderSequence) {
                return;
            }
            console.error(error);
            if (!append) {
                resultGrid.innerHTML = '';
            }
            errorState.classList.remove('hidden');
            resultCount.textContent = 'Data fauna tidak tersedia';
            loadMore.disabled = false;
        }
    };

    const debounceRender = (() => {
        let timer;
        return () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(render, 180);
        };
    })();

    const searchParams = new URLSearchParams(location.search);
    if (searchParams.has('q')) queryInput.value = searchParams.get('q');

    const syncSemanticMode = () => {
        const active = semanticToggle.checked;
        semanticHelp.classList.toggle('hidden', !active);
        semanticStatus?.classList.toggle('hidden', !active);
        semanticToggle.setAttribute('aria-checked', String(active));
        queryInput.placeholder = active
            ? 'Ceritakan fauna yang kamu cari, misalnya pemakan buah di hutan...'
            : 'Cari nama atau nama ilmiah...';
    };

    const semanticRequested = searchParams.get('mode') === 'semantic';
    semanticToggle.checked = semanticRequested;
    syncSemanticMode();
    if (semanticRequested) {
        requestAnimationFrame(() => queryInput.focus({ preventScroll: true }));
    }
    queryInput.addEventListener('input', debounceRender);
    semanticToggle.addEventListener('change', () => {
        syncSemanticMode();
        render();
    });
    document.addEventListener('change', (event) => {
        if (event.target.matches('#filter-fauna [name="status"], #filter-fauna [name="habitat"], #filter-fauna [data-filter-select]')) {
            render();
        }
    });
    const resetFilters = () => {
        document.querySelectorAll('[name="status"], [name="habitat"]').forEach((input) => { input.checked = false; });
        document.querySelectorAll('[data-filter-select]').forEach((select) => { select.value = ''; });
        queryInput.value = '';
        render();
    };
    document.querySelector('[data-filter-reset]')?.addEventListener('click', resetFilters);
    document.querySelector('[data-filter-reset-mobile]')?.addEventListener('click', resetFilters);
    document.querySelectorAll('[data-query-example]').forEach((button) => {
        button.addEventListener('click', () => {
            queryInput.value = button.dataset.queryExample;
            render();
            queryInput.focus();
        });
    });

    loadMore.addEventListener('click', () => render(true));
    document.querySelector('[data-mobile-filter]')?.addEventListener('click', () => {
        syncFilterDrawer();
        drawer?.classList.remove('hidden');
    });
    document.querySelectorAll('[data-filter-close]').forEach((button) => button.addEventListener('click', () => drawer?.classList.add('hidden')));
    drawer?.addEventListener('click', (event) => {
        if (event.target === drawer) drawer.classList.add('hidden');
    });

    render();
}

async function setupHome() {
    const featured = document.querySelector('[data-featured-fauna]');
    if (featured) {
        try {
            const fauna = await getFauna();
            const picks = ['orangutan-kalimantan', 'nasalis-larvatus', 'batagur-borneoensis', 'betta-albimarginata'];
            const faunaBySlug = new Map(fauna.map((animal) => [animal.slug, animal]));
            featured.innerHTML = picks.map((slug) => faunaBySlug.get(slug)).filter(Boolean).map((animal) => cardMarkup(animal, [])).join('');
            document.dispatchEvent(new CustomEvent('jf:results-rendered'));
        } catch (error) {
            console.error(error);
            featured.innerHTML = '<p class="col-span-full text-sm text-muted">Fauna pilihan belum dapat dimuat.</p>';
        }
    }

    const recommendations = document.querySelector('[data-recommendations]');
    if (recommendations) {
        try {
            const items = await getRekomendasi('orangutan-kalimantan');
            recommendations.innerHTML = items.slice(0, 4).map((animal) => {
                const reasons = (animal.alasan_rekomendasi || []).slice(0, 2).join(' · ');
                return `<a href="/eksplorasi/${encodeURIComponent(animal.slug)}" class="group grid min-w-20 shrink-0 justify-items-center gap-2 text-center"><span class="fauna-visual relative grid size-20 place-items-center overflow-hidden rounded-full border border-soft transition group-hover:-translate-y-1">${faunaPhotoMarkup(animal, { className: 'absolute inset-0 size-full object-cover', alt: '', placeholderClass: 'fauna-visual-placeholder-sm' })}</span><span class="text-xs text-muted group-hover:text-fresh-grown">${escapeHtml(animal.nama)}</span>${reasons ? `<span class="max-w-32 text-[.65rem] leading-4 text-muted">${escapeHtml(reasons)}</span>` : ''}</a>`;
            }).join('');
        } catch (error) {
            console.error(error);
        }
    }
}

async function setupDetail() {
    const container = document.querySelector('[data-detail-content]');
    if (!container) return;
    const slug = document.querySelector('[data-detail-slug]').dataset.detailSlug;

    try {
        const animal = await getFaunaDetail(slug);
        const conservationStatus = animal.status_iucn || 'Status konservasi belum tercatat';
        const imageSource = animal.url_sumber_foto || commonsFilePageUrl(animal.gambar);
        const detailFacts = [
            ['Habitat', animal.habitat, 'Belum tercatat'],
            ['Makanan', animal.makanan, 'Belum tercatat'],
            ['Provinsi observasi (agregat)', animal.wilayah_observasi, 'Belum ada catatan provinsi; ini bukan bukti spesies tidak tersebar.'],
            ['Lokasi umum dalam katalog', (animal.lokasi || []).filter((label) => !/^(lokasi\s+)?data\s+tidak\s+ada$/i.test(String(label).trim())), 'Belum tercatat'],
        ];
        container.innerHTML = `<div class="grid gap-8 lg:grid-cols-[1.05fr_.95fr]">
            <div><div class="fauna-visual relative grid h-80 place-items-center overflow-hidden rounded-3xl lg:h-[31rem]">${faunaPhotoMarkup(animal, { className: 'absolute inset-0 size-full object-cover', alt: `Foto ${animal.nama}`, sizes: 'decoding="async"' })}</div>${imageSource ? faunaPhotoAttributionMarkup(animal, 'mt-2 text-xs text-muted') : ''}</div>
            <div class="grid content-center gap-4"><p class="eyebrow">${escapeHtml(animal.kelompok)}</p><h1 class="font-display text-4xl leading-tight sm:text-5xl">${escapeHtml(animal.nama)}</h1><p class="text-sm italic text-muted">${escapeHtml(animal.nama_ilmiah)}</p><div><span class="conservation-chip">${escapeHtml(conservationStatus)}</span></div><p class="mt-2 text-sm leading-7 text-muted">${escapeHtml(animal.deskripsi)}</p>
            <div class="flex flex-wrap gap-2"><button class="btn-secondary" data-favorite="${escapeHtml(animal.slug)}" type="button" aria-pressed="false">♡ Simpan favorit</button></div>
            <div class="mt-3 grid grid-cols-2 gap-3">${detailFacts.map(([label, items, emptyMessage]) => `<section class="rounded-xl border border-soft bg-[var(--page)] p-4"><h2 class="text-xs font-semibold text-fresh-grown">${escapeHtml(label)}</h2><ul class="mt-2 grid gap-1 text-xs leading-5 text-muted">${(items || []).length ? items.map((item) => `<li>• ${escapeHtml(item)}</li>`).join('') : `<li>${escapeHtml(emptyMessage)}</li>`}</ul></section>`).join('')}</div>
            <section class="rounded-xl border border-soft bg-[var(--page)] p-4"><h2 class="text-xs font-semibold text-fresh-grown">Status konservasi & ancaman utama</h2><p class="mt-2 text-xs text-muted">Kategori saat ini: ${escapeHtml(conservationStatus)} <span class="text-amber-200">· Perlu verifikasi sumber IUCN.</span></p><p class="mt-2 text-xs leading-5 text-muted">${animal.ancaman.map(escapeHtml).join(' · ')}</p></section>
            </div></div>`;
        document.querySelector('[data-detail-sources]').innerHTML = (animal.sumber || []).map((source) => `<li class="rounded-xl border border-soft bg-[var(--page)] p-3"><a class="break-all" href="${escapeHtml(source)}" target="_blank" rel="noopener noreferrer">${escapeHtml(source)}</a></li>`).join('');
        const mapNode = document.querySelector('[data-detail-map]');
        if (mapNode) mapNode.dataset.mapSlug = animal.slug;

        // Hanya observasi teragregasi ke provinsi yang tampil sebagai bukti lokasi.
        const lokasiNode = document.querySelector('[data-detail-lokasi]');
        if (lokasiNode) {
            const provinces = animal.wilayah_observasi || [];
            lokasiNode.innerHTML = provinces.length
                ? provinces.map((province) => `<span class="pill text-xs">${escapeHtml(province)}</span>`).join('')
                : '<span class="text-xs text-muted">Belum ada catatan observasi tingkat provinsi; ketiadaan data bukan bukti spesies tidak tersebar.</span>';
        }
        const suggestions = await getRekomendasi(slug);
        document.querySelector('[data-detail-recommendations]').innerHTML = suggestions.length
            ? suggestions.map((item) => {
                const reasons = (item.alasan_rekomendasi || []).slice(0, 2).join(' · ');
                return `<a class="grid min-w-16 shrink-0 justify-items-center gap-2 text-center" href="/eksplorasi/${encodeURIComponent(item.slug)}"><span class="fauna-visual relative grid size-16 place-items-center overflow-hidden rounded-full">${faunaPhotoMarkup(item, { className: 'absolute inset-0 size-full object-cover', alt: '', placeholderClass: 'fauna-visual-placeholder-sm' })}</span><span class="text-xs text-muted">${escapeHtml(item.nama)}</span>${reasons ? `<span class="max-w-28 text-[.65rem] leading-4 text-muted">${escapeHtml(reasons)}</span>` : ''}</a>`;
            }).join('')
            : '<p class="text-sm text-muted">Belum ada fauna terkait yang dapat ditampilkan.</p>';
        document.dispatchEvent(new CustomEvent('jf:results-rendered'));
    } catch (error) {
        console.error(error);
        container.innerHTML = '<div role="alert" class="rounded-2xl border border-rose-300/20 p-6 text-sm text-rose-100">Detail fauna tidak ditemukan atau belum dapat dimuat. <a class="underline" href="/eksplorasi">Kembali ke katalog</a>.</div>';
    }
}

setupDiscovery();
setupHome();
setupDetail();
