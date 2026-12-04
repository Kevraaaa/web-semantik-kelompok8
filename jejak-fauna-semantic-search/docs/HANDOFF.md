# Serah Terima Backend — Jejak Fauna Kalimantan

Project kini memiliki backend API fauna yang berjalan melalui HTTP dan berbasis query SPARQL. `App\Services\SparqlService` membaca `dataset/fauna_kalimantan.ttl` melalui Fuseki/SPARQL HTTP atau fallback parser lokal yang eksplisit, dan memanggil adapter Python `scripts/rdf_semantic.py` (RDFLib) untuk operasi yang membutuhkan RDFLib penuh; ontology `dataset/JejakFauna_Ontology_Final.owl` dibaca sesuai format OWL/XML untuk validasi. Dataset saat ini berisi 4.633 triple dan 193 individual bertipe `jf:Fauna`; validasi terkini melaporkan 19 class, 35 property, 3.257 triple valid, dan 0 error. Foto asli dengan sumber dan label lisensi tercatat tersedia untuk 124 fauna (71 Wikimedia Commons dan 53 iNaturalist); nama pencipta tersedia pada 122 dan URL lisensi pada 55. Sebanyak 69 masih memakai placeholder; 48 dari 53 fauna dengan bukti observasi provinsi memiliki foto. Audit kelengkapan menemukan 92 nama lokal kosong; seluruh 193 kini memiliki tipe kelompok RDF eksplisit. Endpoint dan kontrak aktual tersedia di [docs/API.md](API.md).

Endpoint aktual dan contoh payload tersedia di [docs/API.md](API.md).

## Backend yang sudah tersedia

- Katalog fauna dengan pencarian teks, filter, dan paginasi.
- Nilai filter yang dihitung dari dataset.
- Detail fauna berdasarkan slug.
- Rekomendasi SPARQL berdasarkan kesamaan habitat, makanan, taksonomi, status konservasi, dan kelompok.
- Pencarian semantik menggunakan literal dan relasi RDF, disertai toleransi typo ringan.
- Knowledge graph node/edge yang dibangun dari query SPARQL terhadap relasi RDF.
- Endpoint validasi vocabulary, domain/range, datatype, dan kelengkapan data antara Turtle dan OWL/XML.

## Pengelolaan data dan error

Cache hasil katalog memakai file store Laravel selama 1 jam. Operasi RDF tidak bergantung pada database lokal; error interpreter/parser dikembalikan sebagai HTTP `503` JSON dan dicatat pada log. Validasi request dan error response API telah diuji melalui HTTP. Fallback lokal menggunakan file cache secara eksplisit sehingga endpoint fauna tidak bergantung pada database lokal. Mode Fuseki tidak memakai cache hasil query agar kehilangan koneksi dapat dikembalikan sebagai HTTP `503`.

## 1. Titik sambung `TODO(backend)`

Daftar komentar implementasi yang perlu ditindaklanjuti:

| Lokasi | Integrasi yang perlu dilakukan |
|---|---|
| `routes/web.php` | Periksa route view dan integrasikan controller sesuai tanggung jawab route. |
| `resources/js/api.js` | Katalog, detail, pencarian semantik, rekomendasi, dan graph menggunakan API RDF. Sebaran, laporan, favorit, profil, auth, dan moderasi masih perlu integrasi backend. |
| Alur laporan warga | Form, API penyimpanan, dan moderasi masih perlu dibangun. |
| `resources/js/admin.js` | Kirim keputusan moderasi dan catatan ke API, lalu refresh status berdasarkan respons server. |

Rincian komentar implementasi dapat diperiksa menggunakan:

```powershell
rg -n "TODO\(backend\)" routes resources
```

## 2. Kontrak endpoint

Kontrak aktual endpoint yang sudah diimplementasikan tersedia di [docs/API.md](API.md).

Endpoint yang masih menjadi roadmap dan belum boleh dianggap tersedia:

- `/api/sebaran`
- `/api/laporan-warga`
- `/api/profil/laporan`
- `/api/admin/laporan`
- `/api/profil`
- `/api/favorit`
- `/api/laporan-penemuan`
- `/api/auth`
- Endpoint verifikasi laporan admin

Bentuk payload dan response untuk endpoint yang direncanakan perlu disesuaikan kembali ketika implementasinya dibuat.

## 3. Route web

Route web yang perlu ditinjau untuk integrasi controller:

| Nama route | Path | Tanggung jawab |
|---|---|---|
| `home` | `/` | Beranda dan rekomendasi. |
| `explore` | `/eksplorasi` | Katalog, filter, pencarian. |
| `explore.show` | `/eksplorasi/{slug}` | Detail fauna dan rekomendasi. |
| `map` | `/peta` | Peta persebaran dan laporan publik. |
| `graph` | `/knowledge-graph` | Node dan edge knowledge graph. |
| `login` | `/masuk` | Form dan alur autentikasi. |
| `register` | `/daftar` | Pendaftaran pengguna. |
| `profile` | `/profil` | Data pengguna, favorit, riwayat, dan laporan. |
| `report.create` | `/lapor` | Form dan penyimpanan laporan. |
| `admin.reports` | `/admin/laporan` | Antrean dan moderasi dengan middleware admin. |

## 4. Fitur yang masih mock atau belum tersedia

- Pencarian katalog, pencarian semantik, detail, rekomendasi fauna, filter, dan knowledge graph sudah membaca Turtle lewat query SPARQL. Ini bukan embedding search. Data diambil dari Fuseki (`FUSEKI_ENABLED=true`) atau parser Turtle lokal sebagai fallback; RDFLib hanya dipakai untuk operasi yang membutuhkannya, seperti validasi OWL/XML.
- Peta utama mengarsir provinsi berdasarkan bukti observasi `jf:wilayah_observasi` yang diagregasi dari GBIF; arsiran bukan rentang sebaran. Batas provinsi berasal dari geoBoundaries IDN ADM1 (ODbL 1.0), dan koordinat rinci observasi tidak dipublikasikan. Marker hanya dibuat dari koordinat fauna valid di dataset; laporan warga demo memakai data terpisah.
- Favorit, tema, status login demo (toggle `window.__DUMMY_LOGGED_IN__` di DevTools), dan keputusan moderasi disimpan di `localStorage`.
- Login/daftar hanya validasi browser dan flag demo; lupa kata sandi hanya toast.
- Laporan warga tidak diunggah atau disimpan. Pratinjau foto memakai object URL sementara.
- Profil, riwayat pencarian, aktivitas, serta antrean laporan hanya fixture dummy.
- Aksi setujui/tolak tidak memiliki otorisasi dan tidak mengubah data server.

Endpoint API yang belum tersedia: `/api/sebaran`, `/api/laporan-warga`, `/api/profil/laporan`, `/api/admin/laporan`, `/api/profil`, `/api/favorit`, `/api/laporan-penemuan`, `/api/auth`, dan verifikasi laporan admin.

## 5. Verifikasi backend

Lakukan verifikasi setelah perubahan backend atau integrasi frontend:

Perintah verifikasi:

```powershell
php artisan route:list --path=api
php artisan test
vendor/bin/pint --test
git diff --check
npm run build
```

- Dataset aktual: 4.633 triple, 193 individu `jf:Fauna`, 19 class dan 35 property digunakan, 3.257 triple valid, 0 error.
- PHPUnit: 51/51 lulus dengan ekstensi SQLite dimuat untuk proses PHP CLI.
- `npm run build`: berhasil. Vite menampilkan peringatan bahwa dua asset gambar diselesaikan saat runtime serta chunk graf lebih dari 500 kB.

Pastikan juga dependency Python pada `requirements.txt` terpasang dan konfigurasi path dataset serta ontology sesuai dengan nama file aktual.

Angka jumlah triple, resource fauna, dan hasil pengujian harus diperbarui berdasarkan hasil pemeriksaan terbaru. Jangan mengandalkan angka dari dokumentasi lama tanpa verifikasi ulang.

## 6. Teknologi backend

Teknologi backend saat ini adalah Laravel 13, PHP 8.5, route/controller Laravel, query SPARQL lokal atas Turtle, query SPARQL HTTP melalui Fuseki 6.3.0, RDFLib `7.6.0` sebagai adapter untuk operasi yang membutuhkan RDFLib penuh (validasi OWL/XML) serta sumber data untuk fitur backend, pembaca XML standar untuk OWL/XML, parser Turtle fallback, Laravel file cache, PHPUnit, dan Pint. Koneksi Fuseki/triplestore jarak jauh telah tersedia sebagai opsi melalui `FUSEKI_ENABLED`. Peta, laporan, pengguna, autentikasi, dan moderasi tetap perlu backend terpisah sebelum demo dapat mengklaim fitur tersebut end-to-end. Tahap berikutnya adalah menghubungkan frontend ke endpoint aktual serta menambahkan persistence/authentication untuk laporan dan pengguna.

Pencarian semantik saat ini berbasis data RDF dan aturan pencocokan; jangan menyebutnya sebagai embedding search apabila belum diimplementasikan.

## 7. Menjalankan proyek

Jalankan dari direktori aplikasi:

```powershell
composer install
npm install
python -m pip install -r requirements.txt
npm run dev
php artisan serve
```

Untuk bundle produksi:

```powershell
npm run build
```

## 8. Catatan Apache Jena Fuseki

Dokumentasi dan setup Fuseki yang pernah dibuat dapat dipertahankan sebagai catatan eksperimen atau konfigurasi historis.

Implementasi `SparqlService` yang sedang digunakan memakai jalur Fuseki/SPARQL HTTP bila `FUSEKI_ENABLED=true`, dengan parser Turtle lokal sebagai fallback eksplisit, serta adapter Python RDFLib untuk operasi yang membutuhkan RDFLib penuh. Pastikan dokumentasi menyebut mode yang aktif sesuai konfigurasi, bukan menganggap Fuseki selalu aktif.

Jika Fuseki akan diintegrasikan kembali, dokumentasikan konfigurasi, endpoint, mode read-only, dan pengujian koneksinya secara terpisah.