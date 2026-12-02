# Jejak Fauna API

Dokumentasi ini mencakup route API yang terdaftar pada aplikasi. Semua endpoint mengembalikan JSON. Endpoint fauna dan Jejak Fauna Assistant menggunakan dataset `dataset/fauna_kalimantan.ttl` melalui `App\Services\SparqlService`. Laravel memanggil adapter `scripts/rdf_semantic.py` untuk menjalankan pencarian SPARQL melalui RDFLib. Validasi membaca `dataset/JejakFauna_Ontology_Final.owl` sebagai OWL/XML dengan XML parser, bukan parser RDF/XML.

## Ringkasan endpoint

| Method | URL | Fungsi |
|---|---|---|
| `GET` | `/api/fauna` | Katalog fauna, pencarian teks, filter, dan paginasi |
| `GET` | `/api/fauna/filter-options` | Nilai filter yang tersedia dari dataset |
| `GET` | `/api/fauna/{slug}` | Detail satu fauna |
| `GET` | `/api/fauna/{slug}/rekomendasi` | Rekomendasi fauna serupa |
| `POST` | `/api/pencarian-semantik` | Pencarian berdasarkan kalimat Bahasa Indonesia |
| `GET` | `/api/ontology/validation` | Validasi vocabulary dan data RDF terhadap OWL/XML |
| `GET` | `/api/knowledge-graph` | Node dan edge knowledge graph |
| `POST` | `/api/assistant` | Tanya jawab berdasarkan knowledge base fauna |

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
      "habitat": ["Hutan Hujan Dataran Rendah Kalimantan"],
      "makanan": ["Telur burung"],
      "ancaman": ["Kehilangan Dan Degradasi Habitat Alami"],
      "taksonomi": ["Pongo (Genus)"],
      "famili_key": null,
      "famili": null,
      "wilayah": ["Kalimantan"],
      "upaya_konservasi": ["Perlindungan kawasan habitat dan pemantauan populasi"],
      "latitude": null,
      "longitude": null,
      "gambar": "http://commons.wikimedia.org/wiki/Special:FilePath/Nanga%20with%20male%20baby.jpg",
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

Mencari fauna berdasarkan token, sinonim habitat/makanan/status/kelompok, nama, deskripsi, dan objek relasi RDF. Laravel memanggil adapter `scripts/rdf_semantic.py` untuk menjalankan pencarian SPARQL melalui RDFLib. Scoring semantik menggunakan aturan berbobot, bukan embedding atau reasoner.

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

## `POST /api/assistant`

Jejak Fauna Assistant mengidentifikasi maksud pertanyaan dan menggunakan hasil pencarian semantik untuk menyusun jawaban dari data fauna yang ditemukan. Endpoint ini menerima maksimal 10 request per menit per IP dan memvalidasi `question` sebagai string sepanjang 2–500 karakter.

Request JSON:

```json
{
  "question": "Di mana habitat bekantan?"
}
```

Response `200` jika fauna ditemukan:

```json
{
  "status": "answered",
  "answer": "Menurut knowledge base Jejak Fauna, habitat bekantan adalah Hutan Hujan Tropis.",
  "matches": [
    {
      "slug": "nasalis-larvatus",
      "nama": "bekantan",
      "nama_ilmiah": "Nasalis larvatus"
    }
  ],
  "sources": [
    {
      "fauna": "bekantan",
      "name": "Knowledge base Jejak Fauna",
      "url": null
    },
    {
      "fauna": "bekantan",
      "name": "IUCN Red List",
      "url": "https://www.iucnredlist.org/species/14352/195372486"
    }
  ]
}
```

`status` dapat bernilai `answered`, `clarification`, `not_found`, atau `unsupported`.

- `answered`: jawaban berhasil disusun dari data fauna yang ditemukan.
- `clarification`: pencarian menemukan kandidat tetapi belum dapat mengidentifikasi satu spesies dengan pasti.
- `not_found`: pertanyaan valid tetapi tidak menghasilkan fauna yang cocok.
- `unsupported`: jenis pertanyaan belum didukung oleh data atau kemampuan assistant.

Input invalid menghasilkan `422`. Kegagalan akses knowledge base menghasilkan HTTP `503`.

Jawaban untuk karakteristik menggunakan deskripsi yang tersedia, bukan inferensi ontology. Endpoint ini menggunakan hasil pencarian dari knowledge base dan tidak menjalankan layanan AI eksternal.

## `GET /api/ontology/validation`

Memvalidasi dataset Turtle terhadap ontology OWL/XML tanpa memodifikasi kedua file. Response memisahkan vocabulary yang belum didefinisikan dari vocabulary OWL yang sudah didefinisikan tetapi belum digunakan. Pemeriksaan mencakup namespace, datatype literal, dan integrity check project untuk domain/range serta hubungan fauna; endpoint ini bukan OWL reasoner.

Response `200`:

```json
{
  "data": {
    "triple_count": 3594,
    "fauna_count": 193,
    "class_count": 14,
    "property_count": 21,
    "valid_count": 2463,
    "vocabulary": {
      "namespace": "https://jejakfauna.org/ontology#",
      "namespace_matches": true
    },
    "classes": {
      "used": [
        "Amfibi",
        "Ancaman",
        "Burung",
        "Fauna",
        "Habitat",
        "Ikan",
        "Lokasi",
        "Makanan",
        "Mamalia",
        "Reptil",
        "StatusKonservasi",
        "Taksonomi",
        "UpayaKonservasi",
        "Wilayah"
      ],
      "undefined": [],
      "unused": ["AreaHabitat", "Observasi", "StatusEndemisme", "WilayahPersebaran"]
    },
    "properties": {
      "used": [
        "beradaDiWilayah",
        "berstatusKonservasi",
        "deskripsi",
        "deskripsiAncaman",
        "deskripsiKonservasi",
        "jenisLokasi",
        "kodeIUCN",
        "memakan",
        "mempunyaiAncaman",
        "mempunyaiHabitat",
        "mempunyaiLokasi",
        "mempunyaiUpayaKonservasi",
        "namaHabitat",
        "namaIlmiah",
        "namaLokal",
        "namaLokasi",
        "namaWilayah",
        "sumberKoordinat",
        "termasukTaksonomi",
        "tersebarDi",
        "urlGambar"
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
        "memilikiObservasi",
        "memilikiWilayahPersebaran",
        "namaSumber",
        "panjangTubuh",
        "sumberData",
        "tanggalObservasi",
        "terjadiDiLokasi"
      ]
    },
    "errors": [],
    "warnings": [
      "OWL classes defined but unused by RDF: AreaHabitat, Observasi, StatusEndemisme, WilayahPersebaran.",
      "OWL properties defined but unused by RDF: asWKT, beratTubuh, berstatusEndemisme, coordinateUncertaintyInMeters, hasGeometry, lat, long, memilikiHabitatTerverifikasi, memilikiObservasi, memilikiWilayahPersebaran, namaSumber, panjangTubuh, sumberData, tanggalObservasi, terjadiDiLokasi."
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
- Laravel menjalankan RDFLib sebagai subprocess melalui `scripts/rdf_semantic.py` untuk pengambilan katalog, pencarian semantik, detail, rekomendasi, graph, dan filter.
- OWL/XML digunakan untuk validasi vocabulary dan constraint. Dataset tidak diubah atau dipaksakan menjadi RDF/XML.
- Koordinat peta dibaca dari properti WGS84 `geo:lat` dan `geo:long` pada individu fauna. Koordinat kosong, non-finite, atau di luar rentang latitude/longitude dikembalikan sebagai `null`.
- Dataset yang didokumentasikan berisi 193 resource `jf:Fauna` dan 3.125 triple.
- Peta menggunakan tile OpenStreetMap. Marker laporan warga masih memakai data demo terpisah dari katalog fauna.
- Endpoint laporan warga, autentikasi, favorit, profil, moderasi, dan sebaran GeoJSON belum terdaftar pada route API saat ini.

## Menyiapkan RDFLib

Pasang dependency Python dari root proyek:

```powershell
python -m pip install -r requirements.txt
```

Secara default Laravel menjalankan `python`, membaca file dataset dan ontology di folder `dataset`, dan memberi waktu operasi maksimal 30 detik. Atur `RDF_PYTHON_BINARY`, `RDF_DATASET_PATH`, `RDF_ONTOLOGY_PATH`, atau `RDF_TIMEOUT` pada environment deployment jika lokasi/runtime berbeda.
