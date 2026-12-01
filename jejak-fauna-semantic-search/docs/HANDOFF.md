# Serah Terima Backend — Jejak Fauna Kalimantan

Project memiliki backend API fauna berbasis Laravel dan knowledge base RDF. `App\Services\SparqlService` menjalankan adapter Python `scripts/rdf_semantic.py` untuk memproses dataset RDF menggunakan RDFLib. Dataset utama berada di `dataset/fauna_kalimantan.ttl`, sedangkan ontology `dataset/JejakFauna_Ontology_Final.owl` digunakan untuk validasi dalam format OWL/XML.

Endpoint aktual dan contoh payload tersedia di [docs/API.md](API.md).

## Backend yang sudah tersedia

- Katalog fauna dengan pencarian teks, filter, dan paginasi.
- Nilai filter yang dihitung dari dataset.
- Detail fauna berdasarkan slug.
- Rekomendasi SPARQL berdasarkan kesamaan habitat, makanan, taksonomi, status konservasi, dan kelompok.
- Pencarian semantik menggunakan literal dan relasi RDF, disertai toleransi typo ringan.
- Jejak Fauna Assistant dengan jawaban berdasarkan hasil pencarian semantik dan sumber knowledge base.
- Knowledge graph node/edge yang dibangun dari query SPARQL terhadap relasi RDF.
- Endpoint validasi vocabulary, domain/range, datatype, dan kelengkapan data antara Turtle dan OWL/XML.

## Pengelolaan data dan error

Laravel menjalankan RDFLib sebagai subprocess Python melalui `scripts/rdf_semantic.py`. Operasi RDF tidak bergantung pada database lokal.

Hasil katalog menggunakan Laravel file cache selama 1 jam. Kegagalan interpreter, parser, atau proses RDF dikembalikan sebagai HTTP `503` JSON dan dicatat pada log server.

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

- Katalog, pencarian semantik, detail, rekomendasi, filter, dan knowledge graph membaca data RDF melalui adapter Python RDFLib.
- Peta masih menggunakan GeoJSON atau titik ilustratif; koordinat dan kelimpahan bukan hasil survei.
- Favorit, tema, status login demo, dan keputusan moderasi masih menggunakan penyimpanan frontend.
- Login dan pendaftaran demo belum merupakan autentikasi backend lengkap.
- Laporan warga belum memiliki alur penyimpanan dan moderasi backend lengkap.
- Profil, riwayat pencarian, aktivitas, serta antrean laporan masih memerlukan integrasi data server.
- Aksi moderasi belum boleh dianggap memiliki otorisasi dan persistence server sebelum backend tersedia.

## 5. Verifikasi backend

Lakukan verifikasi setelah perubahan backend atau integrasi frontend:

```powershell
php artisan route:list --path=api
php artisan test
vendor/bin/pint --test
git diff --check
npm run build
```

Pastikan juga dependency Python pada `requirements.txt` terpasang dan konfigurasi path dataset serta ontology sesuai dengan nama file aktual.

Angka jumlah triple, resource fauna, dan hasil pengujian harus diperbarui berdasarkan hasil pemeriksaan terbaru. Jangan mengandalkan angka dari dokumentasi lama tanpa verifikasi ulang.

## 6. Teknologi backend

Teknologi yang digunakan pada jalur backend RDF saat ini:

- Laravel dan PHP.
- Python dan RDFLib.
- Dataset RDF Turtle.
- Ontology OWL/XML untuk validasi.
- SPARQL melalui adapter Python.
- Laravel file cache.
- PHPUnit dan Laravel Pint.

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

Namun, implementasi `SparqlService` yang sedang digunakan menjalankan adapter Python RDFLib. Fuseki tidak boleh disebut sebagai jalur aktif Laravel sebelum ada implementasi koneksi Fuseki yang benar-benar digunakan oleh service.

Jika Fuseki akan diintegrasikan kembali, dokumentasikan konfigurasi, endpoint, mode read-only, dan pengujian koneksinya secara terpisah.