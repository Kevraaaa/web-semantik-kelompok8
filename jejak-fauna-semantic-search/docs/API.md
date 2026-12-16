# Jejak Fauna API

Dokumentasi ini hanya mencakup route API yang benar-benar terdaftar pada aplikasi saat ini. Semua endpoint mengembalikan JSON dan menggunakan dataset `dataset/fauna_kalimantan.ttl` melalui `App\Services\SparqlService`. Dengan `FUSEKI_ENABLED=true`, Laravel mengambil katalog dari Fuseki melalui query SPARQL HTTP read-only. Dengan `FUSEKI_ENABLED=false`, parser Turtle lokal tetap tersedia untuk pengembangan. Validasi membaca `dataset/JejakFauna_Ontology_Final.owl` sebagai OWL/XML dengan XML parser, bukan parser RDF/XML.

## Ringkasan endpoint

| Method | URL | Fungsi |
|---|---|---|
| `GET` | `/api/fauna` | Katalog fauna, pencarian teks, filter, dan paginasi |
| `GET` | `/api/fauna/filter-options` | Nilai filter yang tersedia dari dataset |
| `GET` | `/api/fauna/{slug}` | Detail satu fauna |
| `GET` | `/api/fauna/{slug}/rekomendasi` | Rekomendasi fauna serupa |
| `POST` | `/api/pencarian-semantik` | Pencarian berdasarkan kalimat Bahasa Indonesia |
| `GET` | `/api/ontology/validation` | Validasi vocabulary dan data RDF terhadap OWL/XML |
| `GET` | `/api/fuseki/health` | Health check endpoint Fuseki tanpa detail konfigurasi |
| `GET` | `/api/knowledge-graph` | Node dan edge knowledge graph |

Validasi gagal menggunakan HTTP `422` dengan bentuk umum:

```json
{
  "message": "The page field must be an integer.",
  "errors": {
    "page": ["The page field must be an integer."]
  }
}
```

## `GET /api/fauna`

Mengambil katalog fauna dari resource `jf:Fauna` dengan pencarian teks, filter property RDF, dan paginasi.

Query parameters:

| Parameter | Tipe | Aturan |
|---|---|---|
| `query` | string | Opsional, maksimal 200 karakter; pencocokan nama, nama ilmiah, deskripsi dan toleransi typo pada nama |
| `status[]` | string[] | Opsional; key status seperti `StatusKritis` atau label tampilan `Kritis (CR)` |
| `habitat[]` | string[] | Opsional; key atau label habitat dari dataset |
| `makanan[]` | string[] | Opsional; key atau istilah yang cocok dengan label makanan |
| `kelompok[]` | string[] | Opsional; misalnya `Mamalia`, `Burung`, `Reptil`, `Amfibi`, `Ikan`, `Krustasea`, `Serangga`, `Moluska`, atau `Echinodermata` |
| `famili[]` | string[] | Opsional; key famili hasil relasi taksonomi, misalnya `Bufonidae` |
| `ancaman[]` | string[] | Opsional; key atau label ancaman dari dataset |
| `page` | integer | Opsional, minimal 1; default `1` |
| `per_page` | integer | Opsional, 1–100; default `12` |

Contoh request:

```text
GET /api/fauna?query=orangutan&status[]=StatusKritis&per_page=2
```

Contoh response `200`:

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
      "ancaman": ["Kehilangan dan Degradasi Habitat Alami"],
      "taksonomi": ["Pongo Genus"],
      "famili_key": null,
      "famili": null,
      "wilayah": ["Wilayah Kalimantan"],
      "wilayah_observasi": ["Kalimantan Barat", "Kalimantan Tengah", "Kalimantan Timur"],
      "lokasi": [],
      "upaya_konservasi": ["Perlindungan Kawasan Habitat dan Pemantauan Populasi"],
      "latitude": null,
      "longitude": null,
      "gambar": "http://commons.wikimedia.org/wiki/Special:FilePath/Nanga%20with%20male%20baby.jpg",
      "url_sumber_foto": null,
      "pencipta_foto": null,
      "lisensi_foto": null,
      "url_lisensi_foto": null,
      "url_iucn": "https://www.iucnredlist.org/species/17975/259043172",
      "wikidata": "http://www.wikidata.org/entity/Q599672",
      "sumber": [
        "https://www.iucnredlist.org/species/17975/259043172",
        "http://www.wikidata.org/entity/Q599672"
      ]
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 2,
    "total": 1
  }
}
```

Status lain yang mungkin: `200` dengan `data` kosong untuk filter yang tidak cocok, atau `422` jika parameter tidak valid.

## `GET /api/fauna/filter-options`

Mengambil pilihan filter yang dihitung dari dataset aktif. Tidak menerima parameter.

Response `200`:

```json
{
  "data": {
    "status": {
      "StatusKritis": "Kritis (CR)",
      "StatusTerancam": "Terancam (EN)",
      "StatusRentan": "Rentan (VU)"
    },
    "habitat": {
      "HutanHujanTropis": "Hutan Hujan Tropis"
    },
    "makanan": {
      "BuahbuahanDaunDanSerangga": "Buahbuahan Daun Dan Serangga"
    },
    "kelompok": ["Amfibi", "Burung", "Ikan"],
    "wilayah_observasi": {
      "KalimantanBarat": "Kalimantan Barat",
      "KalimantanTengah": "Kalimantan Tengah",
      "KalimantanTimur": "Kalimantan Timur"
    },
    "famili": {
      "Bufonidae": "Bufonidae"
    },
    "ancaman": {
      "KehilanganDanDegradasiHabitatAlami": "Kehilangan Dan Degradasi Habitat Alami"
    }
  }
}
```

## `GET /api/fauna/{slug}`

Mengambil objek fauna publik berdasarkan slug hasil konversi subject CamelCase Turtle ke kebab-case.

Contoh request:

```text
GET /api/fauna/orangutan-kalimantan
```

Response `200` berbentuk `{ "data": Fauna }` dengan field yang sama seperti item katalog, termasuk habitat, makanan, ancaman, wilayah, dan upaya konservasi.

Jika slug tidak ada, response `404`:

```json
{
  "message": "Fauna tidak ditemukan.",
  "slug": "tidak-ada"
}
```

## `GET /api/fauna/{slug}/rekomendasi`

Mengambil fauna lain melalui relasi SPARQL yang berbagi habitat, makanan, taksonomi, status konservasi, atau kelas kelompok.

Query parameter `limit` opsional, integer 1–20, default `6`.

```text
GET /api/fauna/orangutan-kalimantan/rekomendasi?limit=2
```

Response `200`:

```json
{
  "data": [
    {
      "slug": "...",
      "nama": "..."
    }
  ]
}
```

Slug yang tidak ada menghasilkan `404` dengan format error detail fauna; `limit` invalid menghasilkan `422`.

## `POST /api/pencarian-semantik`

Mencari fauna dengan mencocokkan istilah query terhadap literal nama/deskripsi serta objek relasi RDF (habitat, makanan, ancaman, wilayah, upaya konservasi, status, dan kelompok). Pencarian dilakukan berdasarkan token, sinonim habitat/makanan/status/kelompok, nama, dan deskripsi dari data RDF yang sudah dimuat melalui Fuseki atau fallback lokal. Relasi yang cocok dikembalikan pada `alasan_kecocokan`. Token query juga ditoleransi terhadap typo kecil. Pengambilan data dilakukan dari resource/property dataset; scoring semantik masih berupa aturan berbobot di PHP, bukan embedding atau reasoner.

Request JSON wajib:

```json
{
  "kalimat": "satwa pemakan buah di hutan"
}
```

`kalimat` harus berupa string dengan panjang 2–500 karakter.

Response `200`:

```json
{
  "data": [
    {
      "fauna": {
        "slug": "...",
        "nama": "..."
      },
      "skor": 2,
      "alasan_kecocokan": [
        "makanan: ...",
        "habitat: ..."
      ]
    }
  ]
}
```

Payload kosong, terlalu pendek, atau terlalu panjang menghasilkan `422`.

## `GET /api/fuseki/health`

Mengirim query SPARQL minimal ke endpoint Fuseki yang dikonfigurasi.

Response `200`:

```json
{
  "data": {
    "status": "ok"
  }
}
```

Health check tidak mengembalikan URL, dataset, atau detail konfigurasi lain.
Koneksi gagal, timeout, HTTP error, atau JSON SPARQL tidak valid menghasilkan
HTTP `503` dengan `error: fuseki_unavailable`.

## `GET /api/ontology/validation`

Memvalidasi dataset Turtle terhadap ontology OWL/XML tanpa memodifikasi kedua file. Response memisahkan vocabulary yang belum didefinisikan dari vocabulary OWL yang sudah didefinisikan tetapi belum digunakan. Pemeriksaan mencakup namespace, datatype literal, dan integrity check project untuk domain/range serta hubungan fauna; endpoint ini bukan OWL reasoner.

Response `200`:

```json
{
  "data": {
    "triple_count": 4633,
    "fauna_count": 193,
    "class_count": 19,
    "property_count": 35,
    "valid_count": 3257,
    "vocabulary": {
      "namespace": "https://jejakfauna.org/ontology#",
      "namespace_matches": true
    },
    "classes": {
      "used": [
        "Amfibi",
        "Ancaman",
        "Burung",
        "Echinodermata",
        "Fauna",
        "Habitat",
        "Ikan",
        "Krustasea",
        "Lokasi",
        "Makanan",
        "Mamalia",
        "Moluska",
        "Observasi",
        "Reptil",
        "Serangga",
        "StatusKonservasi",
        "Taksonomi",
        "UpayaKonservasi",
        "Wilayah"
      ],
      "undefined": [],
      "unused": ["AreaHabitat", "Geometry", "StatusEndemisme", "WilayahPersebaran"]
    },
    "properties": {
      "used": [
        "beradaDiWilayah",
        "berstatusKonservasi",
        "deskripsi",
        "deskripsiAncaman",
        "deskripsiKonservasi",
        "geometriDari",
        "geometryFeatureId",
        "jenisLokasi",
        "kodeIUCN",
        "kodeWilayah",
        "lisensiFoto",
        "lisensiGeometri",
        "memakan",
        "memilikiObservasi",
        "mempunyaiAncaman",
        "mempunyaiHabitat",
        "mempunyaiLokasi",
        "mempunyaiUpayaKonservasi",
        "metodeAgregasi",
        "namaHabitat",
        "namaIlmiah",
        "namaLokal",
        "namaLokasi",
        "namaSumber",
        "namaWilayah",
        "penciptaFoto",
        "sumberData",
        "sumberKoordinat",
        "tanggalAgregasi",
        "terjadiDiWilayah",
        "termasukTaksonomi",
        "tersebarDi",
        "urlGambar",
        "urlLisensiFoto",
        "urlSumberFoto"
      ],
      "undefined": [],
      "unused": [
        "asWKT",
        "beratTubuh",
        "berstatusEndemisme",
        "coordinateUncertaintyInMeters",
        "hasGeometry",
        "lat",
        "long",
        "memilikiHabitatTerverifikasi",
        "memilikiWilayahPersebaran",
        "panjangTubuh",
        "tanggalObservasi",
        "terjadiDiLokasi"
      ]
    },
    "errors": [],
    "warnings": [
      "69 fauna individuals have no urlGambar value.",
      "OWL classes defined but unused by RDF: AreaHabitat, Geometry, StatusEndemisme, WilayahPersebaran.",
      "OWL properties defined but unused by RDF: asWKT, beratTubuh, berstatusEndemisme, coordinateUncertaintyInMeters, hasGeometry, lat, long, memilikiHabitatTerverifikasi, memilikiWilayahPersebaran, panjangTubuh, tanggalObservasi, terjadiDiLokasi."
    ]
  }
}
```

`valid_count` menghitung triple unik yang predikatnya berada pada namespace Jejak Fauna dan tidak ditandai invalid oleh integrity check. Satu triple dihitung invalid satu kali walaupun beberapa pemeriksaan melaporkannya. Triple `rdf:type` dan predicate di luar namespace Jejak Fauna tidak masuk hitungan; warning juga tidak mengurangi angka ini. Jadi `valid_count` bukan jumlah seluruh triple yang diinferensikan OWL.

Dalam semantik OWL, beberapa deklarasi domain atau range pada property berlaku secara konjungtif (intersection). Validator tidak menjalankan OWL reasoner. Sebagai kebijakan integritas project, untuk subject/object yang mempunyai tipe eksplisit, semua domain/range deklarasi harus tercakup oleh tipe eksplisit beserta closure `rdfs:subClassOf`; kekurangan dilaporkan sebagai integrity error, bukan pelanggaran inferensi OWL. Subject/object tanpa tipe eksplisit hanya menghasilkan warning sesuai open-world semantics. Object property juga harus menunjuk resource RDF (`URIRef` atau blank node), bukan `Literal`. Dataset kosong menghasilkan hitungan nol dan warning, bukan response sukses berbentuk error.

Kesalahan runtime Python/RDFLib atau file dataset/ontology yang tidak tersedia menghasilkan HTTP `503` JSON, dan detail teknis dicatat pada log server.

## `GET /api/knowledge-graph`

Menghasilkan graph dari fauna, kelompok, habitat, makanan, dan ancaman pada dataset.

Query parameters:

| Parameter | Tipe | Aturan |
|---|---|---|
| `relasi[]` | string[] | Opsional; `hidupDi`, `memakan`, `terancamOleh`, `bagianDari` |
| `limit` | integer | Opsional, 1–200 fauna; default `50` |
| `kelompok` | string | Opsional; batasi graph pada satu kelompok fauna |
| `habitat` | string | Opsional; key habitat dari dataset |

Contoh request:

```text
GET /api/knowledge-graph?relasi[]=hidupDi&kelompok=Amfibi&limit=2
```

Response `200`:

```json
{
  "nodes": [
    {
      "id": "fauna:orangutan-kalimantan",
      "label": "Orangutan kalimantan",
      "type": "fauna",
      "slug": "orangutan-kalimantan"
    }
  ],
  "edges": [
    {
      "from": "fauna:orangutan-kalimantan",
      "to": "habitat:HutanHujanTropis",
      "label": "hidup di",
      "type": "hidupDi"
    }
  ]
}
```

Nilai relasi atau limit yang tidak valid menghasilkan `422`.

## Sumber data dan batasan

- Sumber data: `dataset/fauna_kalimantan.ttl`.
- Dataset berisi 4.633 triple dan 193 individual bertipe `jf:Fauna`; validasi terkini melaporkan 19 class, 35 property, 3.257 triple valid, dan 0 error.
- Foto asli dengan sumber dan label lisensi tercatat tersedia untuk 124 fauna (71 Wikimedia Commons dan 53 iNaturalist); nama pencipta tersedia pada 122 dan URL lisensi pada 55. Sebanyak 69 fauna masih memakai placeholder. Dari 53 fauna dengan bukti observasi provinsi, 48 memiliki foto.
- Seluruh 193 fauna memiliki nama ilmiah, deskripsi, relasi taksonomi, habitat, wilayah katalog, status konservasi, makanan, dan ancaman. Namun, 92 belum memiliki `namaLokal`; hanya 74 relasi taksonomi menunjuk nama yang berakhiran `idae` (keluarga), sementara lainnya merujuk tingkat taksonomi yang lebih luas atau lebih spesifik. `rdfs:seeAlso` tercatat pada 193 fauna dan `owl:sameAs` Wikidata pada 186. Kelengkapan field tidak berarti setiap klaim telah diverifikasi ulang terhadap sumber terkini.
- Dengan `FUSEKI_ENABLED=true`, katalog, detail, filter, dan data awal untuk operasi lain dibaca dari Fuseki melalui query SPARQL HTTP read-only. Jika Fuseki gagal, API mengembalikan `503` dan tidak berpindah ke parser lokal.
- Dengan `FUSEKI_ENABLED=false`, parser Turtle lokal tetap tersedia untuk kompatibilitas pengembangan. Mode ini bukan integrasi Fuseki aktif.
- Pencarian semantik, rekomendasi, dan graph saat ini tetap diproses di PHP setelah data RDF dimuat; perubahan query SPARQL per fitur berada pada tahap implementasi berikutnya.
- Validasi OWL/XML memanggil adapter RDFLib `7.6.0` (`scripts/rdf_semantic.py`) untuk operasi yang membutuhkan RDFLib penuh.
- OWL/XML hanya dipakai untuk validasi vocabulary dan constraint. Dataset tidak diubah atau dipaksakan menjadi RDF/XML.
- Koordinat peta dibaca dari properti WGS84 `geo:lat` dan `geo:long`; koordinat kosong atau tidak valid menjadi `null`, bukan marker. Peta utama mengarsir provinsi berdasarkan `jf:wilayah_observasi`, yaitu catatan GBIF dengan kecocokan nama ilmiah yang diagregasi ke provinsi untuk 53 spesies. Arsiran adalah bukti observasi, bukan rentang sebaran. Data ini tidak menyimpan ID observasi atau koordinat presisi. Batas provinsi berasal dari geoBoundaries IDN ADM1 (ODbL 1.0).
- `wilayah` adalah relasi katalog umum dan bukan bukti bahwa seluruh Kalimantan merupakan rentang sebaran setiap spesies. Detail dan peta menampilkan observasi tingkat provinsi secara terpisah; spesies tanpa catatan provinsi tidak dianggap tidak tersebar.
- Cache file Laravel menyimpan hasil parser Turtle lokal selama 1 jam; perubahan file dataset membentuk cache key baru. Hasil Fuseki tidak dicache.
- Mode Fuseki menggunakan query SPARQL HTTP read-only pada endpoint yang dikonfigurasi; hasil tidak dicache agar kegagalan Fuseki segera terlihat sebagai `503`.
- Mode fallback lokal menggunakan parser Turtle dan cache file Laravel selama 1 jam.
- Jika Fuseki aktif tetapi tidak tersedia, API mengembalikan `503` dengan `error: fuseki_unavailable`, bukan diam-diam beralih ke parser lokal.
- Konfigurasi Fuseki: `FUSEKI_ENABLED`, `FUSEKI_URL`, `FUSEKI_DATASET`, `FUSEKI_QUERY_ENDPOINT`, dan `FUSEKI_TIMEOUT`.
- Peta menggunakan tile OpenStreetMap. Marker laporan warga masih memakai data demo terpisah dari katalog fauna.
- Endpoint laporan warga, autentikasi, favorit, profil, moderasi, dan sebaran GeoJSON belum terdaftar pada route API saat ini.

## Menyiapkan RDFLib

Pasang dependency Python dari root proyek:

```powershell
python -m pip install -r requirements.txt
```

Secara default Laravel menjalankan `python`, membaca file dataset/ontology di folder `dataset`, dan memberi waktu operasi maksimal 30 detik. Atur `RDF_PYTHON_BINARY`, `RDF_SCRIPT_PATH`, `RDF_DATASET_PATH`, `RDF_ONTOLOGY_PATH`, atau `RDF_TIMEOUT` pada environment deployment jika lokasi/runtime berbeda.
