import './toast.js';

// Foto fauna gagal dimuat → sembunyikan foto dan tampilkan ikon fauna yang sudah
// tersedia di kartu (bukan ilustrasi hijau placeholder, agar warna tampilan tetap netral).
document.addEventListener('error', (event) => {
    const image = event.target;
    if (!(image instanceof HTMLImageElement) || !image.hasAttribute('data-fauna-image') || image.dataset.fallbackApplied) {
        return;
    }

    image.dataset.fallbackApplied = 'true';
    delete image.dataset.persistPlaceholder;
    const visual = image.closest('.fauna-visual');

    if (visual?.querySelector('.fauna-visual-placeholder')) {
        image.dataset.placeholder = 'true';
        image.removeAttribute('src');
        return;
    }

    image.src = '/images/fauna-placeholder.svg';
}, true);

// Foto pihak ketiga (Wikimedia Commons) kadang lambat karena rantai pengalihan.
// Selama menunggu, ikon fauna di bawahnya tetap terlihat (bukan area kosong);
// begitu foto selesai dimuat, foto menutupi ikon tersebut.
const IMAGE_LOAD_TIMEOUT = 9000;

// Ikon fauna tampil sebagai latar sampai fotonya benar-benar termuat.
// Foto yang akhirnya datang tetap ditampilkan—tidak dibatalkan hanya karena lambat.
const PLACEHOLDER_SRC = '/images/fauna-placeholder.svg';

// Fauna tanpa urlGambar: ilustrasi placeholder resmi tidak boleh dianggap "foto"
// sehingga ikon fauna tetap dipertahankan di atas ilustrasi tersebut.
const isPlaceholderSource = (image) => {
    const src = image.getAttribute('src') || '';
    return src === '' || src.includes('fauna-placeholder');
};

const revealWhenLoaded = (image) => {
    if (isPlaceholderSource(image)) {
        return;
    }

    if (image.complete && image.naturalWidth > 0) {
        // Foto sudah selesai dimuat sebelum pengamat terpasang (mis. dari cache).
        delete image.dataset.persistPlaceholder;
        delete image.dataset.placeholder;
        return;
    }

    image.dataset.placeholder = 'true';
    image.addEventListener('load', () => {
        if (image.naturalWidth > 0) {
            delete image.dataset.placeholder;
            // Lepas overlay ikon sekarang juga; jangan bergantung pada timer 9 detik
            // yang bisa telat bila peristiwa load terjadi sebelum pengamat siap.
            delete image.dataset.persistPlaceholder;
        }
    }, { once: true });
};

// Bila sumber foto memang gagal, biarkan ikon/ilustrasi placeholder tampil.
const fallbackIfBroken = (image) => {
    if (image.dataset.fallbackApplied || isPlaceholderSource(image) || (image.complete && image.naturalWidth > 0)) {
        return;
    }

    image.dataset.fallbackApplied = 'true';
    delete image.dataset.persistPlaceholder;
    const visual = image.closest('.fauna-visual');

    if (visual?.querySelector('.fauna-visual-placeholder')) {
        image.dataset.placeholder = 'true';
        image.removeAttribute('src');
        return;
    }

    image.src = PLACEHOLDER_SRC;
};

const lazyImageObserver = 'IntersectionObserver' in window
    ? new IntersectionObserver((entries, observer) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;

            observer.unobserve(entry.target);
            window.setTimeout(() => fallbackIfBroken(entry.target), IMAGE_LOAD_TIMEOUT);
        });
    }, { rootMargin: '200px' })
    : null;

// Transitionend di overlay tidak perlu ditangani: CSS menyingkap foto saat
// penanda data-persist-placeholder hilang.

const watchImages = () => {
    document.querySelectorAll('img[data-fauna-image]:not([data-watched])').forEach((image) => {
        image.dataset.watched = 'true';
        revealWhenLoaded(image);

        if (image.loading === 'lazy' && lazyImageObserver) {
            lazyImageObserver.observe(image);
        } else {
            window.setTimeout(() => fallbackIfBroken(image), IMAGE_LOAD_TIMEOUT);
        }
    });
};

watchImages();
document.addEventListener('jf:results-rendered', watchImages);
new MutationObserver(watchImages).observe(document.body, { childList: true, subtree: true });

const page = document.body.dataset.page;

if (page === 'home' || page === 'explore' || page === 'detail') {
    import('./search.js');
}

if (page === 'map' || page === 'home' || page === 'detail' || page === 'admin') {
    import('./map.js');
}

if (page === 'graph' || page === 'home') {
    import('./graph.js');
}

if (page === 'explore' || page === 'detail' || page === 'home') {
    import('./favorites.js');
}

if (page === 'profile') {
    import('./account.js');
}

if (page === 'admin') {
    import('./admin.js');
}

const menuButton = document.querySelector('[data-menu-toggle]');
const mobileMenu = document.querySelector('[data-mobile-menu]');

menuButton?.addEventListener('click', () => {
    const expanded = menuButton.getAttribute('aria-expanded') === 'true';
    menuButton.setAttribute('aria-expanded', String(!expanded));
    mobileMenu?.classList.toggle('hidden', expanded);
});

document.querySelector('[data-account-toggle]')?.addEventListener('click', (event) => {
    const button = event.currentTarget;
    const menu = document.querySelector('[data-account-menu]');
    const expanded = button.getAttribute('aria-expanded') === 'true';
    button.setAttribute('aria-expanded', String(!expanded));
    menu?.classList.toggle('hidden', expanded);
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const accountMenu = document.querySelector('[data-account-menu]');
    const accountToggle = document.querySelector('[data-account-toggle]');
    if (accountMenu && !accountMenu.classList.contains('hidden')) {
        accountMenu.classList.add('hidden');
        accountToggle?.setAttribute('aria-expanded', 'false');
        accountToggle?.focus();
    }
    mobileMenu?.classList.add('hidden');
    menuButton?.setAttribute('aria-expanded', 'false');
    document.querySelector('[data-filter-drawer]')?.classList.add('hidden');
});
