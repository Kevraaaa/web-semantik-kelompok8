# Handoff API Frontend — Jejak Fauna

Dokumen ini adalah kontrak integrasi frontend untuk API Laravel yang benar-benar terdaftar saat ini. Backend menyediakan enam endpoint pada prefix `/api`. Tidak ada endpoint autentikasi, favorit, laporan warga, sebaran, atau perbandingan pada kontrak aktual.

## Base URL dan mode data

Saat Laravel dijalankan lokal:

```text
http://localhost:8000
```

Contoh jika server Laravel dijalankan pada port lain:

```text
http://127.0.0.1:8099
```

Gunakan base URL dari environment frontend, jangan menulis URL Fuseki di frontend. Browser hanya mengakses Laravel; Laravel yang berbicara ke Fuseki.

Mode backend ditentukan oleh `.env` Laravel:

```dotenv
FUSEKI_ENABLED=true
FUSEKI_URL=http://localhost:3030
FUSEKI_DATASET=jejak-fauna
FUSEKI_QUERY_ENDPOINT=/query
```

Dengan konfigurasi tersebut, endpoint query internalnya adalah `http://localhost:3030/jejak-fauna/query`. Jika Fuseki aktif tetapi tidak tersedia, Laravel mengembalikan `503` dan tidak diam-diam memakai fallback. Jika `FUSEKI_ENABLED=false`, backend memakai parser Turtle lokal.

Semua endpoint dibatasi 60 request per menit per client. Jika limit terlampaui, tangani HTTP `429`.

## Ringkasan endpoint

| Method | URL | Kegunaan |
|---|---|---|
| GET | `/api/fauna` | Listing, pencarian teks, filter, pagination |
| GET | `/api/fauna/filter-options` | Mengisi pilihan filter dari dataset |
| GET | `/api/fauna/{slug}` | Detail satu fauna |
| GET | `/api/fauna/{slug}/rekomendasi` | Rekomendasi fauna serupa |
| POST | `/api/pencarian-semantik` | Pencarian kalimat Bahasa Indonesia |
| GET | `/api/knowledge-graph` | Node dan edge knowledge graph |

## 1. Listing fauna

### Request

```text
GET /api/fauna?query=orangutan&status[]=StatusKritis&page=1&per_page=12
```

Parameter opsional:

| Parameter | Tipe | Aturan |
|---|---|---|
| `query` | string | Maksimal 200 karakter; mencari nama, nama ilmiah, dan deskripsi |
| `status[]` | array string | `StatusKritis`, `StatusTerancam`, `StatusRentan` |
| `habitat[]` | array string | Key habitat dari `filter-options` |
| `makanan[]` | array string | Key makanan dari `filter-options` |
| `kelompok[]` | array string | `Mamalia`, `Burung`, `Reptil`, `Amfibi` |
| `ancaman[]` | array string | Key ancaman dari `filter-options` |
| `page` | integer | Minimal 1; default 1 |
| `per_page` | integer | 1–100; default 12 |

### Response `200`

```json
{
  "data": [
    {
      "slug": "orangutan-kalimantan",
      "nama": "Orangutan kalimantan",
      "nama_ilmiah": "Pongo pygmaeus",
      "kelompok": "Mamalia",
      "deskripsi": "Spesies orang utan asli pulau Kalimantan",
      "status_iucn": "Kritis (CR)",
      "habitat": ["Hutan Hujan Tropis"],
      "makanan": ["Telur Burung"],
      "ancaman": ["Kehilangan Dan Degradasi Habitat Alami"],
      "taksonomi": "Pongo Genus",
      "gambar": "http://commons.wikimedia.org/...",
      "url_iucn": "https://www.iucnredlist.org/species/17975/259043172",
      "wikidata": "http://www.wikidata.org/entity/Q599672"
    }
  ],
  "meta": {"page": 1, "per_page": 12, "total": 193}
}
```

`data` kosong dengan status `200` adalah hasil valid jika filter tidak cocok. Verifikasi Fuseki nyata dan fallback lokal sama-sama menghasilkan 193 resource `jf:Fauna`.

## 2. Filter options

### Request

```text
GET /api/fauna/filter-options
```

### Response `200`

```json
{
  "data": {
    "status": {
      "StatusKritis": "Kritis (CR)",
      "StatusTerancam": "Terancam (EN)",
      "StatusRentan": "Rentan (VU)"
    },
    "habitat": {"HutanHujanTropis": "Hutan Hujan Tropis"},
    "makanan": {"BuahbuahanDaunDanSerangga": "Buahbuahan Daun Dan Serangga"},
    "kelompok": ["Amfibi", "Mamalia", "Reptil", "Burung"],
    "ancaman": {"KehilanganDanDegradasiHabitatAlami": "Kehilangan Dan Degradasi Habitat Alami"}
  }
}
```

Frontend sebaiknya memanggil endpoint ini untuk membangun filter, bukan menghardcode seluruh key dataset.

## 3. Detail fauna

### Request

```text
GET /api/fauna/orangutan-kalimantan
```

### Response `200`

```json
{
  "data": {
    "slug": "orangutan-kalimantan",
    "nama": "Orangutan kalimantan",
    "nama_ilmiah": "Pongo pygmaeus",
    "kelompok": "Mamalia",
    "deskripsi": "Spesies orang utan asli pulau Kalimantan",
    "status_iucn": "Kritis (CR)",
    "habitat": ["Hutan Hujan Tropis"],
    "makanan": ["Telur Burung"],
    "ancaman": ["Kehilangan Dan Degradasi Habitat Alami"],
    "taksonomi": "Pongo Genus",
    "gambar": "http://commons.wikimedia.org/...",
    "url_iucn": "https://www.iucnredlist.org/species/17975/259043172",
    "wikidata": "http://www.wikidata.org/entity/Q599672"
  }
}
```

Jika slug tidak ditemukan, response adalah `404`:

```json
{"message":"Fauna tidak ditemukan.","slug":"slug-tidak-ada"}
```

## 4. Recommendations

### Request

```text
GET /api/fauna/orangutan-kalimantan/rekomendasi?limit=6
```

`limit` adalah integer 1–20 dan default-nya 6.

### Response `200`

```json
{
  "data": [
    {
      "slug": "bekantan",
      "nama": "Bekantan",
      "nama_ilmiah": "Nasalis larvatus"
    }
  ]
}
```

Objek fauna rekomendasi memakai field publik yang sama seperti listing/detail. Jika tidak ada kandidat, `data` dapat kosong. Slug acuan yang tidak ada menghasilkan `404`.

## 5. Semantic search

### Request

```http
POST /api/pencarian-semantik
Content-Type: application/json
```

```json
{"kalimat":"satwa pemakan buah di hutan"}
```

### Response `200`

```json
{
  "data": [
    {
      "fauna": {
        "slug": "orangutan-kalimantan",
        "nama": "Orangutan kalimantan"
      },
      "skor": 2,
      "alasan_kecocokan": [
        "makanan: Buahbuahan Daun Dan Serangga",
        "habitat: Hutan Hujan Tropis"
      ]
    }
  ]
}
```

`kalimat` wajib berupa string dengan panjang 2–500 karakter. Response kosong dengan `200` valid jika tidak ada kecocokan. Implementasi saat ini adalah scoring berbasis token, sinonim, dan relasi RDF yang diambil dari sumber aktif; belum menggunakan embedding atau reasoner.

## 6. Knowledge graph

### Request

```text
GET /api/knowledge-graph?relasi[]=hidupDi&limit=50
```

Parameter `relasi[]` yang valid: `hidupDi`, `memakan`, `terancamOleh`, `bagianDari`. `limit` adalah jumlah maksimum fauna, 1–200, default 50.

### Response `200`

```json
{
  "nodes": [
    {"id":"fauna:orangutan-kalimantan","label":"Orangutan kalimantan","type":"fauna","slug":"orangutan-kalimantan"},
    {"id":"habitat:HutanHujanTropis","label":"Hutan Hujan Tropis","type":"habitat"}
  ],
  "edges": [
    {"from":"fauna:orangutan-kalimantan","to":"habitat:HutanHujanTropis","label":"hidup di","type":"hidupDi"}
  ]
}
```

Frontend dapat menampilkan graph kosong jika filter tidak menghasilkan edge. Parameter relasi atau limit yang salah menghasilkan `422`.

## Error handling frontend

| HTTP | Makna | Tindakan frontend |
|---:|---|---|
| 200 | Request berhasil, termasuk hasil kosong | Render data atau empty state |
| 404 | Slug fauna tidak ditemukan | Tampilkan halaman/detail not found |
| 422 | Validasi request gagal | Tampilkan pesan dari `errors` |
| 429 | Rate limit 60 request/menit terlampaui | Tunda request dan tampilkan retry state |
| 503 | Fuseki aktif tetapi tidak tersedia | Tampilkan service unavailable; jangan menganggap data kosong |
| 500 | Kesalahan server tak terduga | Tampilkan error state dan catat untuk backend |

Format validasi:

```json
{
  "message": "The limit field must be at most 200.",
  "errors": {"limit": ["The limit field must be at most 200."]}
}
```

## Contoh JavaScript

```js
const API_BASE_URL = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000';

async function requestApi(path, options = {}) {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    headers: {
      Accept: 'application/json',
      ...(options.body ? { 'Content-Type': 'application/json' } : {}),
      ...options.headers,
    },
    ...options,
  });

  const payload = await response.json().catch(() => ({}));

  if (!response.ok) {
    const error = new Error(payload.message ?? `HTTP ${response.status}`);
    error.status = response.status;
    error.payload = payload;
    throw error;
  }

  return payload;
}

const katalog = await requestApi('/api/fauna?page=1&per_page=12');
const options = await requestApi('/api/fauna/filter-options');
const detail = await requestApi('/api/fauna/orangutan-kalimantan');
const rekomendasi = await requestApi('/api/fauna/orangutan-kalimantan/rekomendasi?limit=6');
const graph = await requestApi('/api/knowledge-graph?limit=50');
const hasilSemantik = await requestApi('/api/pencarian-semantik', {
  method: 'POST',
  body: JSON.stringify({ kalimat: 'satwa pemakan buah di hutan' }),
});
```

Untuk array query parameter, gunakan format yang didukung Laravel, misalnya:

```js
const params = new URLSearchParams({ page: '1', per_page: '12' });
params.append('status[]', 'StatusKritis');
params.append('habitat[]', 'HutanHujanTropis');
const hasil = await requestApi(`/api/fauna?${params}`);
```

## CORS dan arsitektur akses

Jika frontend dirender oleh Laravel pada origin yang sama, misalnya sama-sama `http://localhost:8000`, tidak diperlukan konfigurasi CORS khusus.

Jika frontend berjalan pada origin berbeda, misalnya Vite `http://localhost:5173`, browser akan membutuhkan CORS Laravel. Backend saat ini belum menetapkan allowlist origin frontend tertentu. Tim frontend harus menentukan origin development/production yang resmi sebelum konfigurasi CORS diubah. Jangan menggunakan wildcard untuk deployment yang memerlukan credentials.

Fuseki tidak boleh dipanggil langsung dari browser. Jangan mengekspos port 3030 atau endpoint SPARQL ke frontend; semua akses dilakukan melalui API Laravel.

## Checklist integrasi frontend

- Set `VITE_API_BASE_URL` ke URL Laravel, bukan URL Fuseki.
- Panggil `filter-options` sebelum membangun pilihan filter.
- Gunakan `meta.total`, `meta.page`, dan `meta.per_page` untuk pagination.
- Implementasikan empty state untuk response `200` dengan `data: []` atau graph kosong.
- Implementasikan error state untuk `404`, `422`, `429`, dan `503`.
- Jangan hardcode data fauna dari fixture sebagai sumber produksi.
- Jangan memanggil endpoint Fuseki langsung dari browser.
- Konfirmasi origin frontend sebelum meminta perubahan CORS.

