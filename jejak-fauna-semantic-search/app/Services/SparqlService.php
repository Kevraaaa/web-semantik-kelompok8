<?php

namespace App\Services;

use App\Exceptions\RdfEngineException;
use App\Exceptions\SparqlUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * SparqlService
 *
 * Menyediakan query semantik terhadap dataset RDF/Turtle fauna Kalimantan.
 *
 * Strategi pengambilan data:
 *   1. FUSEKI_ENABLED=true  → query SPARQL HTTP read-only ke Apache Jena Fuseki
 *      (tanpa cache, agar kegagalan Fuseki langsung terlihat sebagai 503).
 *   2. FUSEKI_ENABLED=false → parser Turtle in-process + cache file Laravel 1 jam
 *      untuk kompatibilitas pengembangan; ini bukan mode Fuseki.
 *   3. Mesin Python RDFLib  → adapter `scripts/rdf_semantic.py`, dipakai untuk
 *      operasi yang butuh RDFLib penuh: validasi OWL/XML dan (bila parser lokal
 *      tidak dapat dipakai) operasi katalog.
 *
 * Catatan kompatibilitas: seluruh operasi katalog, pencarian semantik,
 * rekomendasi, dan knowledge graph tetap berjalan di PHP tanpa dependency
 * eksternal. Mesin Python hanya dipanggil bila memang dibutuhkan, sehingga
 * endpoint fauna tidak gagal saat runtime Python tidak tersedia.
 *
 * Dataset: dataset/fauna_kalimantan.ttl
 * Namespace: https://jejakfauna.org/ontology#  (prefix jf:)
 */
class SparqlService
{
    // ------------------------------------------------------------------
    // Konfigurasi
    // ------------------------------------------------------------------

    /** Placeholder gambar saat URL tidak dapat diverifikasi. */
    protected const IMAGE_PLACEHOLDER = '/images/fauna-placeholder.svg';

    /** Ekstensi file gambar yang diizinkan dari Wikimedia Commons. */
    protected const WIKIMEDIA_IMAGE_EXTENSIONS = ['gif', 'jpeg', 'jpg', 'png', 'svg', 'webp'];

    /**
     * Cache key untuk hasil parsing TTL.
     */
    protected const CACHE_KEY = 'jejak_fauna_parsed_ttl_v6';

    /** Durasi cache dalam detik (1 jam). Dataset bersifat statis. */
    protected const CACHE_TTL = 3600;

    /** Mapping kode status IUCN ke label tampilan. */
    protected const STATUS_MAP = [
        'StatusKritis' => 'Kritis (CR)',
        'StatusTerancam' => 'Terancam (EN)',
        'StatusRentan' => 'Rentan (VU)',
    ];

    /** Sinonim query semantik untuk relasi habitat. */
    protected const HABITAT_SYNONYMS = [
        'hutan' => ['HutanHujanTropis', 'HutanLembapDanAliranSungaiKalimantan', 'Hutan', 'HutanRawaDanSungaiKalimantan'],
        'tropis' => ['HutanHujanTropis'],
        'sungai' => ['SungaiDanRawaAirTawarKalimantan', 'PerairanTawarDanSungaiKalimantan', 'HutanLembapDanAliranSungaiKalimantan'],
        'rawa' => ['Rawa', 'HutanRawaDanSungaiKalimantan', 'SungaiDanRawaAirTawarKalimantan'],
        'laut' => ['PerairanPesisirDanMuaraKalimantan', 'PerairanTerumbuKarangKalimantan'],
        'pesisir' => ['PerairanPesisirDanMuaraKalimantan'],
        'terumbu' => ['PerairanTerumbuKarangKalimantan'],
        'karang' => ['PerairanTerumbuKarangKalimantan'],
        'danau' => ['Danau'],
        'perairan' => ['PerairanTawarDanSungaiKalimantan', 'PerairanTawarDanPayauKalimantan', 'PerairanPesisirDanMuaraKalimantan'],
        'air' => ['PerairanTawarDanSungaiKalimantan', 'SungaiDanRawaAirTawarKalimantan', 'DasarSungaiAirTawarKalimantan'],
        'tawar' => ['PerairanTawarDanSungaiKalimantan', 'PerairanTawarDanPayauKalimantan'],
        'payau' => ['PerairanTawarDanPayauKalimantan'],
        'dasar' => ['DasarSungaiAirTawarKalimantan'],
        'perdu' => ['LahanPerdu'],
    ];

    /** Sinonim query semantik untuk relasi makanan. */
    protected const FOOD_SYNONYMS = [
        'buah' => ['BuahbuahanDaunDanSerangga', 'SeranggaDanBuahHutan'],
        'daun' => ['BuahbuahanDaunDanSerangga', 'NektarDanDaun'],
        'nektar' => ['NektarDanDaun'],
        'ikan' => ['IkanDanKrustasea', 'PlanktonDanIkanKecil', 'IkanAmfibiDanMamaliaKecil'],
        'krustasea' => ['IkanDanKrustasea'],
        'udang' => ['IkanDanKrustasea'],
        'serangga' => ['SeranggaKecil', 'SeranggaDanBuahHutan', 'BuahbuahanDaunDanSerangga', 'DetritusOrganikDanSeranggaAir'],
        'plankton' => ['PlanktonDanIkanKecil', 'PlanktonDanPartikelOrganik'],
        'alga' => ['AlgaDanMikroorganisme'],
        'mikroba' => ['AlgaDanMikroorganisme'],
        'detritus' => ['DetritusOrganikDanSeranggaAir', 'DetritusOrganikDasarLaut'],
        'mamalia' => ['IkanAmfibiDanMamaliaKecil'],
        'katak' => ['IkanAmfibiDanMamaliaKecil'],
        'amfibi' => ['IkanAmfibiDanMamaliaKecil'],
        'telur' => ['TelurBurung'],
        'partikel' => ['PlanktonDanPartikelOrganik'],
    ];

    /** Sinonim query semantik untuk status konservasi. */
    protected const STATUS_SYNONYMS = [
        'kritis' => 'StatusKritis',
        'cr' => 'StatusKritis',
        'terancam' => 'StatusTerancam',
        'en' => 'StatusTerancam',
        'rentan' => 'StatusRentan',
        'vu' => 'StatusRentan',
        'langka' => null,
    ];

    /** Sinonim query semantik untuk kelompok fauna. */
    protected const GROUP_SYNONYMS = [
        'mamalia' => 'Mamalia',
        'menyusui' => 'Mamalia',
        'burung' => 'Burung',
        'unggas' => 'Burung',
        'reptil' => 'Reptil',
        'melata' => 'Reptil',
        'buaya' => 'Reptil',
        'ular' => 'Reptil',
        'amfibi' => 'Amfibi',
        'kodok' => 'Amfibi',
        'katak' => 'Amfibi',
    ];

    /** Kelompok fauna yang dikenali dari tipe RDF. */
    protected const KELOMPOK_CLASS = [
        'Mamalia', 'Burung', 'Reptil', 'Amfibi', 'Ikan',
        'Krustasea', 'Serangga', 'Moluska', 'Echinodermata',
    ];

    /** Label cadangan untuk deskripsi dataset yang menyebut kelas fauna. */
    protected const DESKRIPSI_KELOMPOK = [
        'mammal' => 'Mamalia',
        'mammalia' => 'Mamalia',
        'primate' => 'Mamalia',
        'primata' => 'Mamalia',
        'rodent' => 'Mamalia',
        'burung' => 'Burung',
        'bird' => 'Burung',
        'amfibi' => 'Amfibi',
        'amphibian' => 'Amfibi',
        'amphibia' => 'Amfibi',
        'reptil' => 'Reptil',
        'reptile' => 'Reptil',
        'reptilia' => 'Reptil',
        'turtle' => 'Reptil',
        'snake' => 'Reptil',
        'ular' => 'Reptil',
        'crocodyl' => 'Reptil',
        'ikan' => 'Ikan',
        'fish' => 'Ikan',
        'fishes' => 'Ikan',
        'actinopterygii' => 'Ikan',
        'chondrichthyes' => 'Ikan',
        'elasmobranchii' => 'Ikan',
        'ray' => 'Ikan',
        'shark' => 'Ikan',
        'stingray' => 'Ikan',
        'crustacean' => 'Krustasea',
        'serangga' => 'Serangga',
        'insect' => 'Serangga',
        'mollusc' => 'Moluska',
        'bivalvia' => 'Moluska',
        'gastropoda' => 'Moluska',
        'holothuroidea' => 'Echinodermata',
    ];

    /** Path ke file dataset TTL. */
    protected string $ttlPath;

    public function __construct()
    {
        $this->ttlPath = (string) config('services.rdf.dataset_path', base_path('dataset/fauna_kalimantan.ttl'));
    }

    // ==================================================================
    // PUBLIC API
    // ==================================================================

    /**
     * Ambil semua fauna dengan filter opsional + paginasi.
     *
     * Filter keys yang didukung:
     *   query    (string)  – pencarian teks bebas (nama, nama ilmiah, deskripsi)
     *   status   (array)   – ['StatusKritis', 'StatusTerancam', 'StatusRentan']
     *   habitat  (array)   – key habitat, misal ['HutanHujanTropis']
     *   makanan  (array)   – key makanan, misal ['BuahbuahanDaunDanSerangga']
     *   kelompok (array)   – kelompok fauna yang terdeteksi
     *   famili   (array)   – key famili, misal ['Bufonidae']
     *   ancaman  (array)   – key ancaman
     *
     * @return array { data: array, meta: { page, per_page, total } }
     */
    public function listFauna(array $filters = [], int $page = 1, int $perPage = 12): array
    {
        $all = $this->getAllFauna();
        $searchMode = 'none';
        $suggestions = [];

        // Filter status konservasi (menerima key `StatusKritis` maupun label `Kritis (CR)`)
        if (! empty($filters['status'])) {
            $statusFilter = (array) $filters['status'];
            $all = array_filter($all, fn ($f) => $this->matchesStatus($f, $statusFilter));
        }

        // Filter habitat (menerima key RDF maupun label tampilan)
        if (! empty($filters['habitat'])) {
            $habitatFilter = (array) $filters['habitat'];
            $all = array_filter($all, fn ($f) => $this->matchesRelation($f['habitat_keys'], $f['habitat'], $habitatFilter));
        }

        // Filter makanan (menerima key RDF maupun label tampilan)
        if (! empty($filters['makanan'])) {
            $makananFilter = (array) $filters['makanan'];
            $all = array_filter($all, fn ($f) => $this->matchesRelation($f['makanan_keys'], $f['makanan'], $makananFilter));
        }

        // Filter wilayah sebaran (menerima key RDF maupun label tampilan)
        if (! empty($filters['wilayah'])) {
            $wilayahFilter = (array) $filters['wilayah'];
            $all = array_filter($all, fn ($f) => $this->matchesRelation($f['wilayah_keys'], $f['wilayah'], $wilayahFilter));
        }

        // Filter lokasi persebaran (jf:mempunyaiLokasi)
        if (! empty($filters['lokasi'])) {
            $lokasiFilter = (array) $filters['lokasi'];
            $all = array_filter($all, fn ($f) => $this->matchesRelation($f['lokasi_keys'], $f['lokasi'], $lokasiFilter));
        }

        // Filter kelompok (class fauna)
        if (! empty($filters['kelompok'])) {
            $kelompokFilter = (array) $filters['kelompok'];
            $all = array_filter($all, fn ($f) => in_array($f['kelompok'], $kelompokFilter));
        }

        // Filter famili
        if (! empty($filters['famili'])) {
            $familiFilter = (array) $filters['famili'];
            $all = array_filter($all, fn ($f) => in_array($f['famili_key'], $familiFilter));
        }

        // Filter ancaman (menerima key RDF maupun label tampilan)
        if (! empty($filters['ancaman'])) {
            $ancamanFilter = (array) $filters['ancaman'];
            $all = array_filter($all, fn ($f) => $this->matchesRelation($f['ancaman_keys'], $f['ancaman'], $ancamanFilter));
        }

        // Pencarian teks bebas melalui Fuseki atau parser lokal kompatibilitas.
        if (! empty($filters['query'])) {
            $q = mb_strtolower(trim($filters['query']));

            if (config('services.fuseki.enabled')) {
                $search = $this->searchFromFuseki($q);
                $searchMode = $search['mode'];
                $subjects = array_fill_keys($search['subjects'], true);
                $all = array_filter($all, fn ($f) => isset($subjects[$f['subject']]));

                if ($searchMode === 'fuzzy') {
                    $suggestions = array_values(array_map(
                        fn ($f) => [
                            'slug' => $f['slug'],
                            'nama' => $f['nama'],
                            'nama_ilmiah' => $f['nama_ilmiah'],
                        ],
                        array_filter($all, fn ($f) => isset($subjects[$f['subject']])),
                    ));
                }
            } else {
                $exact = array_filter($all, fn ($f) => mb_strtolower($f['nama'] ?? '') === $q
                    || mb_strtolower($f['nama_ilmiah'] ?? '') === $q
                );

                if ($exact !== []) {
                    $all = $exact;
                    $searchMode = 'exact';
                } else {
                    $partial = array_filter($all, fn ($f) => str_contains(mb_strtolower($f['nama'] ?? ''), $q)
                        || str_contains(mb_strtolower($f['nama_ilmiah'] ?? ''), $q)
                        || str_contains(mb_strtolower($f['deskripsi'] ?? ''), $q)
                    );

                    if ($partial !== []) {
                        $all = $partial;
                        $searchMode = 'partial';
                    } elseif (mb_strlen($q) >= 4) {
                        $all = array_filter($all, fn ($f) => $this->similarToName($f, $q));
                        $searchMode = 'fuzzy';
                    } else {
                        $all = [];
                    }
                }
            }
        }

        $all = array_values($all);
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $total = count($all);
        $data = array_slice($all, ($page - 1) * $perPage, $perPage);

        return [
            'data' => array_map(fn ($f) => $this->toPublicFauna($f), $data),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'search_mode' => $searchMode,
                'suggestions' => array_slice($suggestions, 0, 5),
            ],
        ];
    }

    /**
     * Ambil satu fauna berdasarkan slug.
     *
     * Slug dibentuk dari CamelCase subject TTL:
     *   "BettaAlbimarginata" → "betta-albimarginata"
     *
     * @return array|null Objek Fauna publik atau null jika tidak ditemukan.
     */
    public function getFaunaBySlug(string $slug): ?array
    {
        $item = collect($this->getAllFauna())->firstWhere('slug', $slug);

        return $item ? $this->toPublicFauna($item) : null;
    }

    /**
     * Pencarian semantik: cocokkan kalimat bebas ke properti ontologi.
     *
     * Algoritma:
     *  1. Tokenisasi kalimat (stopword removal Bahasa Indonesia)
     *  2. Cocokkan token ke sinonim habitat, makanan, status, kelompok, nama
     *  3. Hitung skor per fauna; kembalikan yang skor > 0 diurutkan DESC
     *
     * @param  string  $kalimat  Contoh: "satwa pemakan buah di hutan tropis"
     * @return array { data: [{ fauna, skor, alasan_kecocokan[] }] }
     */
    public function pencarianSemantik(string $kalimat): array
    {
        $tokens = $this->tokenize($kalimat);
        $results = [];
        $all = $this->getAllFauna();

        if (config('services.fuseki.enabled')) {
            $candidateSubjects = $this->semanticCandidatesFromFuseki($tokens);
            $all = array_filter($all, fn ($f) => isset($candidateSubjects[$f['subject']]));
        }

        foreach ($all as $fauna) {
            [$skor, $alasan] = $this->hitungSkor($fauna, $tokens);
            if ($skor > 0) {
                $results[] = [
                    'fauna' => $this->toPublicFauna($fauna),
                    'skor' => $skor,
                    'alasan_kecocokan' => array_values(array_unique($alasan)),
                ];
            }
        }

        // Tie-breaker konsisten: skor total desc, lalu nama lokal desc,
        // nama ilmiah desc, relasi semantik desc, deskripsi desc, lalu nama
        // terpendek (token lebih spesifik) dan terakhir alfabetis.
        usort($results, function (array $a, array $b): int {
            return ($b['skor'] <=> $a['skor'])
                ?: ($this->matchCount($b, 'nama:') <=> $this->matchCount($a, 'nama:'))
                ?: ($this->matchCount($b, 'nama ilmiah:') <=> $this->matchCount($a, 'nama ilmiah:'))
                ?: ($this->relationMatchCount($b) <=> $this->relationMatchCount($a))
                ?: ($this->matchCount($b, 'deskripsi cocok') <=> $this->matchCount($a, 'deskripsi cocok'))
                ?: (mb_strlen((string) $a['fauna']['nama']) <=> mb_strlen((string) $b['fauna']['nama']))
                ?: (strcasecmp((string) $a['fauna']['nama'], (string) $b['fauna']['nama'])
                    ?: strcasecmp((string) $a['fauna']['slug'], (string) $b['fauna']['slug']));
        });

        return ['data' => array_values($results)];
    }

    /**
     * Ambil rekomendasi fauna berdasarkan kesamaan habitat & status.
     *
     * @param  string  $slug  Slug fauna acuan
     * @param  int  $limit  Jumlah rekomendasi (default 6)
     * @return array { data: Fauna[] }
     */
    public function getRekomendasiBySlug(string $slug, int $limit = 6): array
    {
        $all = $this->getAllFauna();
        $acuan = collect($all)->firstWhere('slug', $slug);

        if (! $acuan) {
            return ['data' => []];
        }

        if (config('services.fuseki.enabled')) {
            return $this->getFusekiRekomendasi($acuan, $all, $limit);
        }

        $scored = [];
        foreach ($all as $f) {
            if ($f['slug'] === $slug) {
                continue;
            }

            $skor = 0;
            // Poin: kelompok sama
            if ($f['kelompok'] === $acuan['kelompok']) {
                $skor += 2;
            }
            // Poin: status sama
            if ($f['status_iucn_key'] === $acuan['status_iucn_key']) {
                $skor += 1;
            }
            // Poin: irisan habitat
            $skor += count(array_intersect($f['habitat_keys'], $acuan['habitat_keys']));
            // Poin: irisan makanan dan taksonomi (relasi RDF)
            $skor += count(array_intersect($f['makanan_keys'], $acuan['makanan_keys']));
            if ($f['famili_key'] !== null && $f['famili_key'] === $acuan['famili_key']) {
                $skor += 1;
            }

            if ($skor > 0) {
                $scored[] = ['fauna' => $f, 'skor' => $skor];
            }
        }

        usort($scored, fn ($a, $b) => $b['skor'] <=> $a['skor']);

        $data = array_map(
            fn ($s) => $this->toPublicFauna($s['fauna']),
            array_slice($scored, 0, max(1, min(20, $limit)))
        );

        return ['data' => array_values($data)];
    }

    /**
     * Cari nama dan deskripsi melalui SPARQL Fuseki.
     *
     * @return array{mode: string, subjects: string[]}
     */
    protected function searchFromFuseki(string $query): array
    {
        $bindings = $this->executeFusekiQuery($this->buildFusekiTextSearchQuery($query));
        $matches = [];

        foreach ($bindings as $binding) {
            $subject = $this->bindingValue($binding, 'subject');
            $name = $this->bindingValue($binding, 'name');

            if ($subject !== null && $name !== null) {
                $matches[$this->localName($subject)][] = mb_strtolower(trim($name));
            }
        }

        $exact = [];
        $partial = [];
        foreach ($matches as $subject => $names) {
            if (in_array($query, $names, true)) {
                $exact[] = $subject;
            } else {
                $partial[] = $subject;
            }
        }

        if ($exact !== []) {
            return ['mode' => 'exact', 'subjects' => $exact];
        }

        if ($partial !== []) {
            return ['mode' => 'partial', 'subjects' => $partial];
        }

        $nameBindings = $this->executeFusekiQuery($this->buildFusekiNameSearchQuery());
        $fuzzy = [];

        foreach ($nameBindings as $binding) {
            $subject = $this->bindingValue($binding, 'subject');
            $name = $this->bindingValue($binding, 'name');

            if ($subject === null || $name === null) {
                continue;
            }

            $percent = $this->nameSimilarity($query, $name);
            if ($percent >= 75) {
                $fuzzy[$this->localName($subject)] = max($fuzzy[$this->localName($subject)] ?? 0, $percent);
            }
        }

        arsort($fuzzy);

        return [
            'mode' => 'fuzzy',
            'subjects' => array_slice(array_keys($fuzzy), 0, 5),
        ];
    }

    /**
     * Bangun query pencarian teks dengan input pengguna yang telah di-escape.
     */
    protected function buildFusekiTextSearchQuery(string $query): string
    {
        $literal = $this->sparqlStringLiteral(mb_strtolower(trim($query)));

        return <<<SPARQL
PREFIX jf: <https://jejakfauna.org/ontology#>
PREFIX rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT DISTINCT ?subject ?name
WHERE {
    ?subject rdf:type jf:Fauna .
    {
        ?subject jf:namaLokal ?name .
    } UNION {
        ?subject jf:namaIlmiah ?name .
    } UNION {
        ?subject rdfs:label ?name .
    } UNION {
        ?subject jf:deskripsi ?name .
    }
    FILTER(CONTAINS(LCASE(STR(?name)), LCASE($literal)))
}
ORDER BY ?subject ?name
SPARQL;
    }

    /**
     * Ambil semua nama lokal, ilmiah, dan label untuk toleransi typo.
     */
    protected function buildFusekiNameSearchQuery(): string
    {
        return <<<'SPARQL'
PREFIX jf: <https://jejakfauna.org/ontology#>
PREFIX rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT DISTINCT ?subject ?name
WHERE {
    ?subject rdf:type jf:Fauna .
    {
        ?subject jf:namaLokal ?name .
    } UNION {
        ?subject jf:namaIlmiah ?name .
    } UNION {
        ?subject rdfs:label ?name .
    }
}
ORDER BY ?subject ?name
SPARQL;
    }

    /**
     * Pilih kandidat semantik melalui relasi RDF Fuseki.
     *
     * @param  string[]  $tokens
     * @return array<string, true>
     */
    protected function semanticCandidatesFromFuseki(array $tokens): array
    {
        $relationValues = $this->semanticRelationValues($tokens);
        $unions = [];

        if ($relationValues['habitat'] !== []) {
            $unions[] = $this->semanticRelationUnion(
                'jf:mempunyaiHabitat',
                $relationValues['habitat'],
                'habitat',
            );
        }

        if ($relationValues['makanan'] !== []) {
            $unions[] = $this->semanticRelationUnion(
                'jf:memakan',
                $relationValues['makanan'],
                'makanan',
            );
        }

        if ($relationValues['status'] !== []) {
            $unions[] = $this->semanticRelationUnion(
                'jf:berstatusKonservasi',
                $relationValues['status'],
                'status',
            );
        }

        if ($relationValues['kelompok'] !== []) {
            $unions[] = $this->semanticRelationUnion(
                'rdf:type',
                $relationValues['kelompok'],
                'kelompok',
            );
        }

        if ($tokens !== []) {
            // VALUES ?term diletakkan di dalam SETIAP cabang UNION. Menaruhnya
            // di luar grup UNION (sebelum blok `{ ... } UNION { ... }`) membuat
            // Fuseki 5.1.0 mengembalikan 0 binding sehingga token nama fauna
            // (mis. "orangutan", "pongo") tidak pernah menghasilkan kandidat.
            $termValues = implode(' ', array_map(
                fn ($token) => $this->sparqlStringLiteral($token),
                $tokens,
            ));
            $values = "VALUES ?term { {$termValues} }";
            $unions[] = <<<SPARQL
{
    {$values}
    ?fauna jf:namaLokal ?concept .
    FILTER(CONTAINS(LCASE(STR(?concept)), LCASE(?term)))
    BIND("nama" AS ?relation)
} UNION {
    {$values}
    ?fauna jf:namaIlmiah ?concept .
    FILTER(CONTAINS(LCASE(STR(?concept)), LCASE(?term)))
    BIND("nama" AS ?relation)
} UNION {
    {$values}
    ?fauna rdfs:label ?concept .
    FILTER(CONTAINS(LCASE(STR(?concept)), LCASE(?term)))
    BIND("nama" AS ?relation)
} UNION {
    {$values}
    ?fauna jf:deskripsi ?concept .
    FILTER(CONTAINS(LCASE(STR(?concept)), LCASE(?term)))
    BIND("deskripsi" AS ?relation)
}
SPARQL;
        } else {
            $values = '';
        }

        if ($unions === []) {
            return [];
        }

        $query = <<<SPARQL
PREFIX jf: <https://jejakfauna.org/ontology#>
PREFIX rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT DISTINCT ?fauna ?relation ?concept
WHERE {
    ?fauna rdf:type jf:Fauna .
    {
        {$this->indentSparqlUnion($unions)}
    }
}
SPARQL;

        $candidateSubjects = [];
        foreach ($this->executeFusekiQuery($query) as $binding) {
            $fauna = $this->bindingValue($binding, 'fauna');

            if ($fauna !== null) {
                $candidateSubjects[$this->localName($fauna)] = true;
            }
        }

        return $candidateSubjects;
    }

    /**
     * @param  string[]  $values
     */
    protected function semanticRelationUnion(string $predicate, array $values, string $relation): string
    {
        $concepts = implode(' ', array_map(
            fn ($value) => 'jf:'.$value,
            $values,
        ));

        return <<<SPARQL
{
    ?fauna {$predicate} ?concept .
    VALUES ?concept { {$concepts} }
    BIND("{$relation}" AS ?relation)
}
SPARQL;
    }

    /**
     * @param  string[]  $tokens
     * @return array{habitat: string[], makanan: string[], status: string[], kelompok: string[]}
     */
    protected function semanticRelationValues(array $tokens): array
    {
        $values = [
            'habitat' => [],
            'makanan' => [],
            'status' => [],
            'kelompok' => [],
        ];

        foreach ($tokens as $token) {
            foreach (self::HABITAT_SYNONYMS as $word => $keys) {
                if ($token === $word) {
                    $values['habitat'] = array_merge($values['habitat'], $keys);
                }
            }

            foreach (self::FOOD_SYNONYMS as $word => $keys) {
                if ($token === $word) {
                    $values['makanan'] = array_merge($values['makanan'], $keys);
                }
            }

            foreach (self::STATUS_SYNONYMS as $word => $key) {
                if ($token === $word) {
                    // `langka` (key null) berarti status konservasi yang diketahui
                    // (Kritis/Terancam/Rentan), bukan fauna tanpa status.
                    $values['status'] = array_merge($values['status'], $this->statusKeysFor($key));
                }
            }

            foreach (self::GROUP_SYNONYMS as $word => $group) {
                if ($token === $word) {
                    $values['kelompok'][] = $group;
                }
            }
        }

        foreach ($values as &$relationValues) {
            $relationValues = array_values(array_unique($relationValues));
        }
        unset($relationValues);

        return $values;
    }

    /**
     * Ambil rekomendasi relasi dari Fuseki.
     *
     * @param  array<string, mixed>  $acuan
     * @param  array<int, array<string, mixed>>  $all
     * @return array{data: array<int, array<string, mixed>>}
     */
    protected function getFusekiRekomendasi(array $acuan, array $all, int $limit): array
    {
        $matches = $this->recommendationMatchesFromFuseki($acuan['subject']);
        $scored = [];

        foreach ($all as $fauna) {
            if ($fauna['slug'] === $acuan['slug'] || ! isset($matches[$fauna['subject']])) {
                continue;
            }

            $score = 0;
            $reasons = [];
            $faunaMatches = $matches[$fauna['subject']];

            if (isset($faunaMatches['kelompok'])) {
                $score += 2;
                $reasons[] = 'kelompok: '.$fauna['kelompok'];
            }

            if (isset($faunaMatches['status'])) {
                $score += 1;
                $reasons[] = 'status: '.($fauna['status_iucn'] ?? 'dilindungi');
            }

            foreach ($faunaMatches['habitat'] ?? [] as $concept) {
                $score++;
                $reasons[] = 'habitat: '.$this->humanize($concept);
            }

            foreach ($faunaMatches['makanan'] ?? [] as $concept) {
                $score++;
                $reasons[] = 'makanan: '.$this->humanize($concept);
            }

            if (isset($faunaMatches['famili'])) {
                $score++;
                $reasons[] = 'famili: '.($fauna['famili'] ?? 'taksonomi sama');
            }

            if ($score > 0) {
                $scored[] = [
                    'fauna' => $fauna,
                    'skor' => $score,
                    'alasan' => array_values(array_unique($reasons)),
                ];
            }
        }

        usort($scored, fn ($a, $b) => $b['skor'] <=> $a['skor']
            ?: strcasecmp($a['fauna']['nama'], $b['fauna']['nama']));

        $data = array_map(function ($item): array {
            $fauna = $this->toPublicFauna($item['fauna']);
            $fauna['alasan_rekomendasi'] = $item['alasan'];

            return $fauna;
        }, array_slice($scored, 0, max(1, min(20, $limit))));

        return ['data' => array_values($data)];
    }

    /**
     * @return array<string, array<string, string[]>>
     */
    protected function recommendationMatchesFromFuseki(string $subject): array
    {
        $query = $this->buildFusekiRecommendationQuery($subject);
        $matches = [];

        foreach ($this->executeFusekiQuery($query) as $binding) {
            $candidate = $this->bindingValue($binding, 'candidate');
            $relation = $this->bindingValue($binding, 'relation');
            $concept = $this->bindingValue($binding, 'concept');

            if ($candidate === null || $relation === null || $concept === null) {
                continue;
            }

            $candidateSubject = $this->localName($candidate);
            $conceptKey = $this->localName($concept);
            $matches[$candidateSubject][$relation][] = $conceptKey;
        }

        foreach ($matches as &$candidateMatches) {
            foreach ($candidateMatches as &$relationMatches) {
                $relationMatches = array_values(array_unique($relationMatches));
            }
            unset($relationMatches);
        }
        unset($candidateMatches);

        return $matches;
    }

    protected function buildFusekiRecommendationQuery(string $subject): string
    {
        $target = $this->sparqlIri($subject);

        return <<<SPARQL
PREFIX jf: <https://jejakfauna.org/ontology#>
PREFIX rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#>

SELECT DISTINCT ?candidate ?relation ?concept
WHERE {
    BIND({$target} AS ?target)
    ?candidate rdf:type jf:Fauna .
    {
        ?target jf:mempunyaiHabitat ?concept .
        ?candidate jf:mempunyaiHabitat ?concept .
        BIND("habitat" AS ?relation)
    } UNION {
        ?target jf:memakan ?concept .
        ?candidate jf:memakan ?concept .
        BIND("makanan" AS ?relation)
    } UNION {
        ?target jf:berstatusKonservasi ?concept .
        ?candidate jf:berstatusKonservasi ?concept .
        BIND("status" AS ?relation)
    } UNION {
        ?target jf:termasukTaksonomi ?concept .
        ?candidate jf:termasukTaksonomi ?concept .
        BIND("famili" AS ?relation)
    } UNION {
        ?target rdf:type ?concept .
        ?candidate rdf:type ?concept .
        VALUES ?concept {
            jf:Mamalia jf:Burung jf:Reptil jf:Amfibi jf:Ikan
            jf:Krustasea jf:Serangga jf:Moluska jf:Echinodermata
        }
        BIND("kelompok" AS ?relation)
    }
    FILTER(?candidate != ?target)
}
SPARQL;
    }

    protected function sparqlStringLiteral(string $value): string
    {
        $escaped = str_replace(
            ['\\', '"', "\n", "\r", "\t"],
            ['\\\\', '\\"', '\\n', '\\r', '\\t'],
            $value,
        );

        return '"'.$escaped.'"';
    }

    protected function sparqlIri(string $subject): string
    {
        return '<https://jejakfauna.org/ontology#'.$subject.'>';
    }

    /**
     * @param  string[]  $unions
     */
    protected function indentSparqlUnion(array $unions): string
    {
        return implode(' UNION ', $unions);
    }

    /**
     * Daftar key status konservasi yang dimaksud oleh sinonim status.
     * Nilai `null` pada STATUS_SYNONYMS (mis. "langka") berarti semua status
     * konservasi yang diketahui, bukan fauna tanpa status.
     *
     * @return string[]
     */
    protected function statusKeysFor(?string $key): array
    {
        return $key === null ? array_keys(self::STATUS_MAP) : [$key];
    }

    /**
     * Jumlah alasan kecocokan yang diawali prefix tertentu.
     */
    protected function matchCount(array $result, string $prefix): int
    {
        return count(array_filter(
            $result['alasan_kecocokan'] ?? [],
            fn ($reason) => str_starts_with((string) $reason, $prefix),
        ));
    }

    /**
     * Jumlah alasan kecocokan yang berasal dari relasi semantik
     * (habitat, makanan, status, kelompok).
     */
    protected function relationMatchCount(array $result): int
    {
        return count(array_filter(
            $result['alasan_kecocokan'] ?? [],
            fn ($reason) => (bool) preg_match('/^(habitat|makanan|status|kelompok):/', (string) $reason),
        ));
    }

    protected function nameSimilarity(string $query, string $name): float
    {
        $query = mb_strtolower(trim($query));
        $name = mb_strtolower(trim($name));
        $queryWords = preg_split('/[^a-z0-9]+/', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $nameWords = preg_split('/[^a-z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $best = 0.0;

        foreach ($queryWords as $queryWord) {
            foreach ($nameWords as $nameWord) {
                similar_text($queryWord, $nameWord, $percent);
                $best = max($best, $percent);
            }
        }

        return $best;
    }

    /**
     * Ambil data knowledge-graph (node & edge) dari dataset.
     *
     * Relasi yang di-generate:
     *   hidupDi     – Fauna → Habitat
     *   memakan     – Fauna → Makanan
     *   terancamOleh – Fauna → Ancaman
     *   bagianDari  – Fauna → Kelompok (Mamalia / Burung / …)
     *
     * @param  array  $relasiFilter  Filter tipe relasi (kosong = semua)
     * @param  int  $limit  Maks jumlah fauna (hindari graph terlalu besar)
     * @param  string|null  $kelompok  Fokuskan graph pada satu kelompok fauna
     * @param  string|null  $habitat  Fokuskan graph pada satu key habitat
     * @return array { nodes: [], edges: [] }
     */
    public function getKnowledgeGraph(
        array $relasiFilter = [],
        int $limit = 50,
        ?string $kelompok = null,
        ?string $habitat = null,
    ): array {
        $fauna = $this->getAllFauna();

        // Fokus kelompok: hanya fauna dengan kelompok tersebut.
        if ($kelompok !== null && $kelompok !== '') {
            $fauna = array_filter($fauna, fn ($f) => $f['kelompok'] === $kelompok);
        }

        // Fokus habitat: hanya fauna yang hidup di habitat tersebut.
        if ($habitat !== null && $habitat !== '') {
            $fauna = array_filter($fauna, fn ($f) => in_array($habitat, $f['habitat_keys'], true));
        }

        $all = array_slice(array_values($fauna), 0, max(1, min(200, $limit)));
        $nodes = [];
        $edges = [];
        $nodeIds = [];

        $addNode = function (string $id, string $label, string $type, ?string $slug = null) use (&$nodes, &$nodeIds) {
            if (! isset($nodeIds[$id])) {
                $nodeIds[$id] = true;
                $node = ['id' => $id, 'label' => $label, 'type' => $type];
                if ($slug) {
                    $node['slug'] = $slug;
                }
                $nodes[] = $node;
            }
        };

        $addEdge = function (string $from, string $to, string $label, string $type) use (&$edges, $relasiFilter) {
            if (empty($relasiFilter) || in_array($type, $relasiFilter)) {
                $edges[] = compact('from', 'to', 'label', 'type');
            }
        };

        foreach ($all as $f) {
            $fId = 'fauna:'.$f['slug'];
            $addNode($fId, $f['nama'] ?? $f['subject'], 'fauna', $f['slug']);

            // Kelompok
            if ($f['kelompok'] !== 'Lainnya') {
                $kId = 'kelompok:'.$f['kelompok'];
                $addNode($kId, $f['kelompok'], 'kelompok');
                $addEdge($fId, $kId, 'bagian dari', 'bagianDari');
            }

            // Habitat
            foreach ($f['habitat_keys'] as $key) {
                $hId = 'habitat:'.$key;
                $addNode($hId, $this->humanize($key), 'habitat');
                $addEdge($fId, $hId, 'hidup di', 'hidupDi');
            }

            // Makanan
            foreach ($f['makanan_keys'] as $key) {
                $mId = 'makanan:'.$key;
                $addNode($mId, $this->humanize($key), 'makanan');
                $addEdge($fId, $mId, 'memakan', 'memakan');
            }

            // Ancaman
            foreach ($f['ancaman_keys'] as $key) {
                $aId = 'ancaman:'.$key;
                $addNode($aId, $this->humanize($key), 'ancaman');
                $addEdge($fId, $aId, 'terancam oleh', 'terancamOleh');
            }
        }

        return [
            'nodes' => array_values($nodes),
            'edges' => $edges,
        ];
    }

    /**
     * Ambil semua nilai enum yang tersedia di dataset (untuk filter UI).
     *
     * @return array { status: [], habitat: [], makanan: [], kelompok: [], famili: [], ancaman: [] }
     */
    public function getFilterOptions(): array
    {
        $all = $this->getAllFauna();

        $statusList = [];
        $habitatList = [];
        $makananList = [];
        $kelompokList = [];
        $familiList = [];
        $ancamanList = [];
        $lokasiList = [];
        $wilayahObservasiList = [];

        foreach ($all as $f) {
            if ($f['status_iucn_key']) {
                $statusList[$f['status_iucn_key']] = $f['status_iucn'];
            }
            foreach ($f['lokasi_keys'] as $i => $key) {
                $lokasiList[$key] = $f['lokasi'][$i] ?? $this->humanize($key);
            }
            foreach ($f['wilayah_observasi_keys'] as $i => $key) {
                $wilayahObservasiList[$key] = $f['wilayah_observasi'][$i] ?? $this->humanize($key);
            }
            foreach ($f['habitat_keys'] as $i => $key) {
                $habitatList[$key] = $f['habitat'][$i] ?? $this->humanize($key);
            }
            foreach ($f['makanan_keys'] as $i => $key) {
                $makananList[$key] = $f['makanan'][$i] ?? $this->humanize($key);
            }
            if ($f['kelompok'] !== 'Lainnya') {
                $kelompokList[] = $f['kelompok'];
            }
            if ($f['famili_key']) {
                $familiList[$f['famili_key']] = $f['famili'];
            }
            foreach ($f['ancaman_keys'] as $i => $key) {
                $ancamanList[$key] = $f['ancaman'][$i] ?? $this->humanize($key);
            }
        }

        $kelompokList = array_values(array_unique($kelompokList));
        sort($kelompokList);

        return [
            'status' => $statusList,
            'habitat' => $habitatList,
            'makanan' => $makananList,
            'kelompok' => $kelompokList,
            'famili' => $familiList,
            'ancaman' => $ancamanList,
            'lokasi' => $lokasiList,
            'wilayah_observasi' => $wilayahObservasiList,
        ];
    }

    /**
     * Validasi dataset Turtle terhadap ontology OWL/XML.
     *
     * Membutuhkan RDFLib, sehingga dijalankan melalui adapter Python
     * `scripts/rdf_semantic.py` (operasi `validate`). File dataset dan ontology
     * hanya dibaca, tidak diubah.
     *
     * @return array { triple_count: int, fauna_count: int, classes: array, properties: array, errors: array, warnings: array }
     */
    public function validateRdfAgainstOntology(): array
    {
        return $this->runPython('validate');
    }

    // ==================================================================
    // INTERNAL: PENGAMBILAN DATA
    // ==================================================================

    /**
     * Ambil semua fauna: Fuseki (bila aktif) atau parser lokal + cache file.
     */
    protected function getAllFauna(): array
    {
        if (config('services.fuseki.enabled')) {
            return $this->loadFromFuseki();
        }

        // Cache key mencakup path + mtime dataset agar perubahan file (atau override
        // config seperti di test) tidak membaca cache basi.
        $cacheKey = self::CACHE_KEY.'_local_'.md5($this->ttlPath.'|'.(string) @filemtime($this->ttlPath));

        return Cache::store('file')->remember(
            $cacheKey,
            self::CACHE_TTL,
            fn (): array => $this->parseTtl(),
        );
    }

    /**
     * Periksa koneksi dan kemampuan query SPARQL Fuseki.
     *
     * @return array{status: string}
     */
    public function healthCheck(): array
    {
        $this->executeFusekiQuery('SELECT (1 AS ?health) WHERE {}');

        return ['status' => 'ok'];
    }

    /**
     * Load fauna resources from Fuseki using a read-only SPARQL query.
     *
     * Hasil tidak dicache agar kegagalan Fuseki langsung terlihat sebagai 503
     * dan tidak diam-diam beralih ke parser lokal.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadFromFuseki(): array
    {
        $query = <<<'SPARQL'
PREFIX jf: <https://jejakfauna.org/ontology#>
PREFIX rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#>

SELECT ?subject ?predicate ?object ?observedRegion
WHERE {
    ?subject rdf:type jf:Fauna ;
             ?predicate ?object .
    OPTIONAL {
        ?subject jf:memilikiObservasi ?observation .
        ?observation jf:terjadiDiWilayah ?observedRegion .
    }
}
ORDER BY ?subject ?predicate ?object
SPARQL;

        $bindings = $this->executeFusekiQuery($query);
        $fauna = [];

        foreach ($bindings as $binding) {
            $subject = $this->bindingValue($binding, 'subject');
            $predicate = $this->bindingValue($binding, 'predicate');
            $object = $this->bindingValue($binding, 'object');

            if ($subject === null || $predicate === null || $object === null) {
                continue;
            }

            $subjectName = $this->localName($subject);
            $fauna[$subjectName] ??= $this->newFaunaEntry($subjectName);
            $this->parseFusekiProperty($fauna[$subjectName], $predicate, $object);
            $observedRegion = $this->bindingValue($binding, 'observedRegion');

            if ($observedRegion !== null) {
                $regionKey = $this->localName($observedRegion);
                $this->appendRelation($fauna[$subjectName], 'wilayah_observasi', $regionKey);
            }
        }

        foreach ($fauna as &$item) {
            $this->inferKelompok($item);
            $this->resolveDisplayName($item);
        }
        unset($item);

        return array_values($fauna);
    }

    /**
     * Execute one read-only SPARQL query against the configured Fuseki endpoint.
     *
     * @return array<int, array<string, array<string, string>>>
     */
    protected function executeFusekiQuery(string $query): array
    {
        $endpoint = rtrim((string) config('services.fuseki.url'), '/')
            .'/'.trim((string) config('services.fuseki.dataset'), '/')
            .'/'.ltrim((string) config('services.fuseki.query_endpoint'), '/');

        try {
            $response = Http::acceptJson()
                ->asForm()
                ->timeout((int) config('services.fuseki.timeout', 10))
                ->post($endpoint, ['query' => $query]);
        } catch (ConnectionException $exception) {
            $message = mb_strtolower($exception->getMessage());
            $reason = str_contains($message, 'timed out') || str_contains($message, 'timeout')
                ? 'timeout'
                : 'connection';

            Log::error('Fuseki SPARQL request failed.', [
                'reason' => $reason,
                'exception' => $exception::class,
                'timeout_seconds' => (int) config('services.fuseki.timeout', 10),
            ]);

            throw new SparqlUnavailableException(
                'Tidak dapat terhubung ke Fuseki.',
                previous: $exception,
            );
        }

        if ($response->failed()) {
            Log::error('Fuseki returned an HTTP error.', [
                'status' => $response->status(),
            ]);

            throw new SparqlUnavailableException(
                'Fuseki mengembalikan HTTP '.$response->status().'.'
            );
        }

        $bindings = $response->json('results.bindings');

        if (! is_array($bindings)) {
            Log::error('Fuseki returned invalid SPARQL JSON.', [
                'status' => $response->status(),
            ]);

            throw new SparqlUnavailableException('Response Fuseki bukan hasil SPARQL JSON yang valid.');
        }

        return $bindings;
    }

    /**
     * Map one RDF predicate returned by Fuseki to the existing public model.
     */
    protected function parseFusekiProperty(array &$item, string $predicate, string $object): void
    {
        $property = $this->localName($predicate);
        $value = $this->localName($object);

        if ($property === 'namaLokal') {
            $item['nama'] = $object;
        } elseif ($property === 'label') {
            $item['rdfs_label'] = $object;
        } elseif ($property === 'namaIlmiah') {
            $item['nama_ilmiah'] = $object;
        } elseif ($property === 'deskripsi') {
            $item['deskripsi'] = $object;
        } elseif ($property === 'urlGambar') {
            $item['url_gambar'] = $this->validatedImageUrl($object);
        } elseif ($property === 'urlSumberFoto') {
            $item['url_sumber_foto'] = $object;
        } elseif ($property === 'penciptaFoto') {
            $item['pencipta_foto'] = $object;
        } elseif ($property === 'lisensiFoto') {
            $item['lisensi_foto'] = $object;
        } elseif ($property === 'urlLisensiFoto') {
            $item['url_lisensi_foto'] = $object;
        } elseif ($property === 'berstatusKonservasi') {
            $item['status_iucn_key'] = $value;
            $item['status_iucn'] = self::STATUS_MAP[$value] ?? $value;
        } elseif ($property === 'mempunyaiHabitat') {
            $this->appendRelation($item, 'habitat', $value);
        } elseif ($property === 'memakan') {
            $this->appendRelation($item, 'makanan', $value);
        } elseif ($property === 'mempunyaiAncaman') {
            $this->appendRelation($item, 'ancaman', $value);
        } elseif ($property === 'mempunyaiUpayaKonservasi') {
            $this->appendRelation($item, 'upaya_konservasi', $value);
        } elseif ($property === 'tersebarDi') {
            $this->appendRelation($item, 'wilayah', $value);
        } elseif ($property === 'mempunyaiLokasi') {
            $this->appendRelation($item, 'lokasi', $value);
        } elseif ($property === 'memilikiObservasi') {
            if (! in_array($value, $item['observasi_keys'], true)) {
                $item['observasi_keys'][] = $value;
            }
        } elseif ($property === 'termasukTaksonomi') {
            $item['taksonomi'] = $this->humanize($value);

            if ($item['famili_key'] === null && preg_match('/idae$/', $value)) {
                $item['famili_key'] = $value;
                $item['famili'] = $this->humanize($value);
            }
        } elseif ($property === 'seeAlso') {
            $item['url_iucn'] = $object;
        } elseif ($property === 'sameAs') {
            $item['wikidata_uri'] = $object;
        } elseif ($property === 'lat') {
            $item['latitude'] = $this->validCoordinate($object, 90);
        } elseif ($property === 'long') {
            $item['longitude'] = $this->validCoordinate($object, 180);
        } elseif ($property === 'type') {
            $this->parseTypes($item, 'jf:'.$value);
        }
    }

    /**
     * Append a relation key and its display label without duplicates.
     */
    protected function appendRelation(array &$item, string $field, string $key): void
    {
        $keysField = $field.'_keys';

        if (in_array($key, $item[$keysField], true)) {
            return;
        }

        $item[$keysField][] = $key;
        $item[$field][] = $this->humanize($key);
    }

    /**
     * Read a value from a SPARQL JSON binding.
     */
    protected function bindingValue(array $binding, string $name): ?string
    {
        $value = $binding[$name]['value'] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Return the local fragment of a URI or the original literal value.
     */
    protected function localName(string $value): string
    {
        $fragment = strrchr($value, '#');

        if ($fragment !== false) {
            return substr($fragment, 1);
        }

        $slash = strrchr($value, '/');

        return $slash === false ? $value : substr($slash, 1);
    }

    // ==================================================================
    // INTERNAL: PARSING TTL
    // ==================================================================

    /**
     * Parse file Turtle line-by-line menjadi array PHP.
     *
     * Format yang didukung:
     *
     *   @prefix jf: <...> .
     *   jf:SubjectName a jf:Fauna, jf:Mamalia ;
     *       jf:namaLokal "..."^^xsd:string ;
     *       ...
     *
     * Asumsi: setiap subjek diawali di kolom 0 (tidak indented),
     * setiap predikasi diindentasi dengan spasi/tab.
     */
    protected function parseTtl(): array
    {
        if (! file_exists($this->ttlPath)) {
            throw new \RuntimeException("Dataset tidak ditemukan: {$this->ttlPath}");
        }

        $lines = file($this->ttlPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $fauna = [];
        $current = null;
        $typeStatementPending = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Skip prefix declarations dan komentar
            if ($trimmed === '' || str_starts_with($trimmed, '@prefix') || str_starts_with($trimmed, '#')) {
                continue;
            }

            // Baris pembuka: "jf:SubjectName a jf:Fauna ..."
            if (preg_match('/^jf:(\w+)\s+a\s+(.+)/', $trimmed, $m)) {
                if ($current !== null) {
                    $fauna[] = $current;
                }
                $current = $this->newFaunaEntry($m[1]);
                $typeDeclaration = explode(';', $m[2], 2)[0];
                $current['is_fauna'] = str_contains($typeDeclaration, 'jf:Fauna');
                $this->parseTypes($current, $typeDeclaration);
                $typeStatementPending = ! str_contains($m[2], ';') && ! str_contains($m[2], '.');
                // Jika ada predikasi lain di baris yang sama setelah " ;"
                $this->parseProperty($current, $trimmed);

                continue;
            }

            // Lanjutan deklarasi rdf:type multi-baris (dipisah koma)
            if ($current !== null && $typeStatementPending && preg_match('/^\s+jf:\w+(?:\s*,)?\s*[;,]?\s*$/', $line)) {
                if (str_contains($trimmed, 'jf:Fauna')) {
                    $current['is_fauna'] = true;
                }
                $this->parseTypes($current, $trimmed);
                $typeStatementPending = str_ends_with(trim($trimmed), ',');

                continue;
            }

            // Baris properti (indented)
            if ($current !== null && preg_match('/^\s+(jf:|rdfs:|owl:|geo:)/', $line)) {
                if (str_contains($trimmed, 'jf:Fauna')) {
                    $current['is_fauna'] = true;
                }

                $this->parseProperty($current, $trimmed);
            }
        }

        // Simpan entri terakhir
        if ($current !== null) {
            $fauna[] = $current;
        }

        // Hanya resource bertipe jf:Fauna yang dipublikasikan.
        $fauna = array_values(array_filter($fauna, fn (array $item) => $item['is_fauna']));
        $observationData = $this->parseObservationData($lines);

        foreach ($fauna as &$item) {
            $observationKeys = array_merge(
                $item['observasi_keys'],
                $observationData['fauna'][$item['subject']] ?? [],
            );

            foreach (array_unique($observationKeys) as $observationKey) {
                foreach ($observationData['regions'][$observationKey] ?? [] as $regionKey) {
                    $this->appendRelation($item, 'wilayah_observasi', $regionKey);
                }
            }

            $this->inferKelompok($item);
            $this->resolveDisplayName($item);
        }
        unset($item);

        return $fauna;
    }

    /**
     * Read observation-to-region links that may be serialized separately from
     * the fauna description in Turtle.
     *
     * @param  array<int, string>  $lines
     * @return array{
     *     fauna: array<string, array<int, string>>,
     *     regions: array<string, array<int, string>>
     * }
     */
    protected function parseObservationData(array $lines): array
    {
        $data = ['fauna' => [], 'regions' => []];
        $currentObservation = null;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if (preg_match('/^jf:(\w+)\s+jf:memilikiObservasi\s+jf:(\w+)/', $trimmed, $match)) {
                $data['fauna'][$match[1]][] = $match[2];

                if (preg_match_all('/jf:(\w+)/', substr($trimmed, strpos($trimmed, 'jf:memilikiObservasi') + strlen('jf:memilikiObservasi')), $objects)) {
                    foreach ($objects[1] as $observationKey) {
                        if (! in_array($observationKey, $data['fauna'][$match[1]], true)) {
                            $data['fauna'][$match[1]][] = $observationKey;
                        }
                    }
                }
            }

            if (preg_match('/^jf:(\w+)\s+a\s+jf:Observasi\b/', $trimmed, $match)) {
                $currentObservation = $match[1];
                $data['regions'][$currentObservation] ??= [];

                continue;
            }

            if ($currentObservation !== null
                && preg_match('/jf:terjadiDiWilayah\s+jf:(\w+)/', $trimmed, $match)
                && ! in_array($match[1], $data['regions'][$currentObservation], true)
            ) {
                $data['regions'][$currentObservation][] = $match[1];
            }
        }

        return $data;
    }

    /**
     * Buat array kosong untuk satu entri fauna.
     */
    protected function newFaunaEntry(string $subject): array
    {
        return [
            'subject' => $subject,
            'is_fauna' => false,
            'slug' => $this->subjectToSlug($subject),
            'nama' => null,
            'nama_ilmiah' => null,
            'deskripsi' => null,
            'kelompok' => 'Lainnya',
            'status_iucn' => null,
            'status_iucn_key' => null,
            'habitat' => [],
            'habitat_keys' => [],
            'makanan' => [],
            'makanan_keys' => [],
            'ancaman' => [],
            'ancaman_keys' => [],
            'wilayah' => [],
            'wilayah_keys' => [],
            'wilayah_observasi' => [],
            'wilayah_observasi_keys' => [],
            'observasi_keys' => [],
            'lokasi' => [],
            'lokasi_keys' => [],
            'upaya_konservasi' => [],
            'upaya_konservasi_keys' => [],
            'taksonomi' => null,
            'famili_key' => null,
            'famili' => null,
            'latitude' => null,
            'longitude' => null,
            'url_gambar' => null,
            'url_sumber_foto' => null,
            'pencipta_foto' => null,
            'lisensi_foto' => null,
            'url_lisensi_foto' => null,
            'url_iucn' => null,
            'wikidata_uri' => null,
            'rdfs_label' => null,
        ];
    }

    /**
     * Parse deklarasi rdf:type untuk menentukan kelompok fauna.
     */
    protected function parseTypes(array &$item, string $typeStr): void
    {
        preg_match_all('/jf:(\w+)/', $typeStr, $matches);

        foreach (self::KELOMPOK_CLASS as $kelas) {
            if (in_array($kelas, $matches[1], true)) {
                $item['kelompok'] = $kelas;

                return; // ambil kelompok pertama yang cocok
            }
        }
    }

    /**
     * Ekstrak nilai dari satu baris predikasi TTL dan simpan ke $item.
     */
    protected function parseProperty(array &$item, string $line): void
    {
        // Datatype properties (literal string)
        if (preg_match('/rdfs:label\s+"([^"]+)"/', $line, $m)) {
            $item['rdfs_label'] = $m[1];
        }
        if (preg_match('/jf:namaLokal\s+"([^"]+)"/', $line, $m)) {
            $item['nama'] = $m[1];
        }
        if (preg_match('/jf:namaIlmiah\s+"([^"]+)"/', $line, $m)) {
            $item['nama_ilmiah'] = $m[1];
        }
        if (preg_match('/jf:deskripsi\s+"([^"]+)"/', $line, $m)) {
            $item['deskripsi'] = $m[1];
        }
        if (preg_match('/jf:urlGambar\s+"([^"]+)"/', $line, $m)) {
            $item['url_gambar'] = $this->validatedImageUrl($m[1]);
        }
        if (preg_match('/jf:urlSumberFoto\s+"([^"]+)"/', $line, $m)) {
            $item['url_sumber_foto'] = $m[1];
        }
        if (preg_match('/jf:penciptaFoto\s+"([^"]*)"/', $line, $m)) {
            $item['pencipta_foto'] = $m[1];
        }
        if (preg_match('/jf:lisensiFoto\s+"([^"]*)"/', $line, $m)) {
            $item['lisensi_foto'] = $m[1];
        }
        if (preg_match('/jf:urlLisensiFoto\s+"([^"]+)"/', $line, $m)) {
            $item['url_lisensi_foto'] = $m[1];
        }

        // Object properties → status
        $statusKeys = $this->objectKeysForPredicate($line, 'berstatusKonservasi');
        if ($statusKeys !== []) {
            $statusKey = $statusKeys[0];
            $item['status_iucn_key'] = $statusKey;
            $item['status_iucn'] = self::STATUS_MAP[$statusKey] ?? $statusKey;
        }

        // Object properties → habitat (bisa lebih dari satu)
        foreach ($this->objectKeysForPredicate($line, 'mempunyaiHabitat') as $key) {
            if (! in_array($key, $item['habitat_keys'])) {
                $item['habitat_keys'][] = $key;
                $item['habitat'][] = $this->humanize($key);
            }
        }

        // Object properties → makanan
        foreach ($this->objectKeysForPredicate($line, 'memakan') as $key) {
            if (! in_array($key, $item['makanan_keys'])) {
                $item['makanan_keys'][] = $key;
                $item['makanan'][] = $this->humanize($key);
            }
        }

        // Object properties → ancaman
        foreach ($this->objectKeysForPredicate($line, 'mempunyaiAncaman') as $key) {
            if (! in_array($key, $item['ancaman_keys'])) {
                $item['ancaman_keys'][] = $key;
                $item['ancaman'][] = $this->humanize($key);
            }
        }

        // Object properties → wilayah sebaran
        foreach ($this->objectKeysForPredicate($line, 'tersebarDi') as $key) {
            if (! in_array($key, $item['wilayah_keys'])) {
                $item['wilayah_keys'][] = $key;
                $item['wilayah'][] = $this->humanize($key);
            }
        }

        // Object properties → lokasi persebaran (individu jf:Lokasi)
        foreach ($this->objectKeysForPredicate($line, 'mempunyaiLokasi') as $key) {
            if (! in_array($key, $item['lokasi_keys'])) {
                $item['lokasi_keys'][] = $key;
                $item['lokasi'][] = $this->humanize($key);
            }
        }
        foreach ($this->objectKeysForPredicate($line, 'memilikiObservasi') as $key) {
            if (! in_array($key, $item['observasi_keys'], true)) {
                $item['observasi_keys'][] = $key;
            }
        }

        // Object properties → upaya konservasi
        foreach ($this->objectKeysForPredicate($line, 'mempunyaiUpayaKonservasi') as $key) {
            if (! in_array($key, $item['upaya_konservasi_keys'])) {
                $item['upaya_konservasi_keys'][] = $key;
                $item['upaya_konservasi'][] = $this->humanize($key);
            }
        }

        // Object properties → taksonomi (famili diambil dari genus/famili berakhiran -idae)
        foreach ($this->objectKeysForPredicate($line, 'termasukTaksonomi') as $key) {
            $item['taksonomi'] = $this->humanize($key);

            if ($item['famili_key'] === null && preg_match('/idae$/', $key)) {
                $item['famili_key'] = $key;
                $item['famili'] = $this->humanize($key);
            }
        }

        // Koordinat WGS84 (geo:lat / geo:long). Hanya nilai numerik yang dipakai;
        // komentar seperti "geo:lat  : data tidak ada" tidak menghasilkan marker.
        if (preg_match('/geo:lat\s+(-?\d+(?:\.\d+)?)(?![\w:.-])/', $line, $m)) {
            $item['latitude'] = $this->validCoordinate($m[1], 90);
        }
        if (preg_match('/geo:long\s+(-?\d+(?:\.\d+)?)(?![\w:.-])/', $line, $m)) {
            $item['longitude'] = $this->validCoordinate($m[1], 180);
        }

        // URI references
        if (preg_match('/rdfs:seeAlso\s+<([^>]+)>/', $line, $m)) {
            $item['url_iucn'] = $m[1];
        }
        if (preg_match('/owl:sameAs\s+<([^>]+)>/', $line, $m)) {
            $item['wikidata_uri'] = $m[1];
        }
    }

    /**
     * Ambil semua objek jf untuk satu predikat, termasuk nilai yang dipisahkan koma.
     *
     * @return string[]
     */
    protected function objectKeysForPredicate(string $line, string $predicate): array
    {
        if (! preg_match('/jf:'.preg_quote($predicate, '/').'\s+([^;.]+)/', $line, $propertyMatch)) {
            return [];
        }

        preg_match_all('/jf:(\w+)/', $propertyMatch[1], $objectMatches);

        return $objectMatches[1];
    }

    /**
     * Tentukan nama tampilan fauna.
     *
     * Dataset memakai literal "data tidak ada" pada sebagian `jf:namaLokal`.
     * Nilai itu bukan nama hewan, jadi diganti berurutan dari `rdfs:label`
     * (nama umum pada dataset), lalu nama ilmiah, lalu humanisasi subject.
     * Data fauna tidak dihapus hanya karena namanya kosong.
     */
    protected function resolveDisplayName(array &$item): void
    {
        $nama = $this->cleanName($item['nama'] ?? null);
        $label = $this->cleanName($item['rdfs_label'] ?? null);
        $ilmiah = $this->cleanName($item['nama_ilmiah'] ?? null);

        $item['nama'] = $nama ?? $label ?? $ilmiah ?? $this->humanize($item['subject']);
        $item['nama_ilmiah'] = $ilmiah ?? $label ?? $nama ?? $this->humanize($item['subject']);
    }

    /**
     * Kembalikan nama yang layak tampil, atau null bila kosong/placeholder.
     */
    protected function cleanName(?string $value): ?string
    {
        $name = trim((string) $value);

        if ($name === ''
            || preg_match('/^(data\s+tidak\s+ada|tidak\s+diketahui|n\/?a|-+)$/i', $name) === 1
        ) {
            return null;
        }

        return $name;
    }

    /**
     * Tentukan kelompok dari deskripsi hanya jika tipe RDF tidak menyediakannya.
     */
    protected function inferKelompok(array &$item): void
    {
        if ($item['kelompok'] !== 'Lainnya') {
            return;
        }

        $description = mb_strtolower($item['deskripsi'] ?? '');

        foreach (self::DESKRIPSI_KELOMPOK as $term => $kelompok) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/u', $description)) {
                $item['kelompok'] = $kelompok;

                return;
            }
        }
    }

    /**
     * Ubah nilai koordinat menjadi float, atau null bila non-finite/di luar rentang.
     */
    protected function validCoordinate(string|float|int $value, float $limit): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $coordinate = (float) $value;

        if (! is_finite($coordinate) || $coordinate < -$limit || $coordinate > $limit) {
            return null;
        }

        return $coordinate;
    }

    // ==================================================================
    // INTERNAL: PENCARIAN SEMANTIK
    // ==================================================================

    /**
     * Tokenisasi kalimat query Bahasa Indonesia.
     * Hapus stopword umum dan karakter non-alfa.
     */
    protected function tokenize(string $kalimat): array
    {
        $stopwords = [
            'di', 'ke', 'dari', 'yang', 'dan', 'atau', 'dengan', 'untuk',
            'pada', 'ini', 'itu', 'adalah', 'satwa', 'fauna', 'kalimantan',
            'spesies', 'jenis', 'hewan', 'binatang', 'hidup', 'tinggal',
            'merupakan', 'termasuk', 'yaitu', 'seperti', 'ada', 'sangat',
        ];

        $kalimat = preg_replace('/[^a-zA-Z0-9\s]/u', ' ', mb_strtolower($kalimat));
        $words = preg_split('/\s+/', trim($kalimat), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_diff($words, $stopwords));
    }

    /**
     * Hitung skor kecocokan antara satu fauna dan daftar token.
     *
     * @return array [int $skor, string[] $alasan]
     */
    protected function hitungSkor(array $fauna, array $tokens): array
    {
        $skor = 0;
        $alasan = [];

        // Sinonim habitat: token → array key habitat yang cocok
        $habitatSinonim = [
            'hutan' => ['HutanHujanTropis', 'HutanLembapDanAliranSungaiKalimantan', 'Hutan', 'HutanRawaDanSungaiKalimantan'],
            'tropis' => ['HutanHujanTropis'],
            'sungai' => ['SungaiDanRawaAirTawarKalimantan', 'PerairanTawarDanSungaiKalimantan', 'HutanLembapDanAliranSungaiKalimantan'],
            'rawa' => ['Rawa', 'HutanRawaDanSungaiKalimantan', 'SungaiDanRawaAirTawarKalimantan'],
            'laut' => ['PerairanPesisirDanMuaraKalimantan', 'PerairanTerumbuKarangKalimantan'],
            'pesisir' => ['PerairanPesisirDanMuaraKalimantan'],
            'terumbu' => ['PerairanTerumbuKarangKalimantan'],
            'karang' => ['PerairanTerumbuKarangKalimantan'],
            'danau' => ['Danau'],
            'perairan' => ['PerairanTawarDanSungaiKalimantan', 'PerairanTawarDanPayauKalimantan', 'PerairanPesisirDanMuaraKalimantan'],
            'air' => ['PerairanTawarDanSungaiKalimantan', 'SungaiDanRawaAirTawarKalimantan', 'DasarSungaiAirTawarKalimantan'],
            'tawar' => ['PerairanTawarDanSungaiKalimantan', 'PerairanTawarDanPayauKalimantan'],
            'payau' => ['PerairanTawarDanPayauKalimantan'],
            'dasar' => ['DasarSungaiAirTawarKalimantan'],
            'perdu' => ['LahanPerdu'],
        ];

        // Sinonim makanan
        $makananSinonim = [
            'buah' => ['BuahbuahanDaunDanSerangga', 'SeranggaDanBuahHutan'],
            'daun' => ['BuahbuahanDaunDanSerangga', 'NektarDanDaun'],
            'nektar' => ['NektarDanDaun'],
            'ikan' => ['IkanDanKrustasea', 'PlanktonDanIkanKecil', 'IkanAmfibiDanMamaliaKecil'],
            'krustasea' => ['IkanDanKrustasea'],
            'udang' => ['IkanDanKrustasea'],
            'serangga' => ['SeranggaKecil', 'SeranggaDanBuahHutan', 'BuahbuahanDaunDanSerangga', 'DetritusOrganikDanSeranggaAir'],
            'plankton' => ['PlanktonDanIkanKecil', 'PlanktonDanPartikelOrganik'],
            'alga' => ['AlgaDanMikroorganisme'],
            'mikroba' => ['AlgaDanMikroorganisme'],
            'detritus' => ['DetritusOrganikDanSeranggaAir', 'DetritusOrganikDasarLaut'],
            'mamalia' => ['IkanAmfibiDanMamaliaKecil'],
            'katak' => ['IkanAmfibiDanMamaliaKecil'],
            'amfibi' => ['IkanAmfibiDanMamaliaKecil'],
            'telur' => ['TelurBurung'],
            'partikel' => ['PlanktonDanPartikelOrganik'],
        ];

        // Sinonim status
        $statusSinonim = [
            'kritis' => 'StatusKritis',
            'cr' => 'StatusKritis',
            'terancam' => 'StatusTerancam',
            'en' => 'StatusTerancam',
            'rentan' => 'StatusRentan',
            'vu' => 'StatusRentan',
            'langka' => null, // cocok semua status
        ];

        // Sinonim kelompok
        $kelompokSinonim = [
            'mamalia' => 'Mamalia',
            'menyusui' => 'Mamalia',
            'burung' => 'Burung',
            'unggas' => 'Burung',
            'reptil' => 'Reptil',
            'melata' => 'Reptil',
            'buaya' => 'Reptil',
            'ular' => 'Reptil',
            'amfibi' => 'Amfibi',
            'kodok' => 'Amfibi',
            'katak' => 'Amfibi',
        ];

        foreach ($tokens as $token) {
            // Prioritas bobot: nama lokal (5) > nama ilmiah (4) > relasi
            // semantik (1 per relasi) > deskripsi (1, deskripsi dataset
            // cenderung generik seperti "species of fish").
            if ($this->containsWord($fauna['nama'] ?? '', $token)) {
                $skor += 5;
                $alasan[] = 'nama: '.($fauna['nama'] ?? $fauna['subject']);
            }

            if ($this->containsWord($fauna['nama_ilmiah'] ?? '', $token)) {
                $skor += 4;
                $alasan[] = 'nama ilmiah: '.($fauna['nama_ilmiah'] ?? $fauna['subject']);
            }

            // Deskripsi (bobot rendah): deskripsi di dataset cenderung generik
            // ("species of fish", "spesies serangga") jadi sudah diturunkan.
            if ($this->containsWord($fauna['deskripsi'] ?? '', $token)) {
                $skor += 1;
                $alasan[] = 'deskripsi cocok';
            }

            // Habitat
            foreach ($habitatSinonim as $kata => $keys) {
                if ($token === $kata) {
                    $matched = array_intersect($fauna['habitat_keys'], $keys);
                    if (! empty($matched)) {
                        $skor++;
                        $alasan[] = 'habitat: '.$this->humanize(reset($matched));
                    }
                }
            }

            // Makanan
            foreach ($makananSinonim as $kata => $keys) {
                if ($token === $kata) {
                    $matched = array_intersect($fauna['makanan_keys'], $keys);
                    if (! empty($matched)) {
                        $skor++;
                        $alasan[] = 'makanan: '.$this->humanize(reset($matched));
                    }
                }
            }

            // Status
            foreach ($statusSinonim as $kata => $key) {
                if ($token === $kata) {
                    $statusKeys = $this->statusKeysFor($key);
                    $faunaStatus = $fauna['status_iucn_key'] ?? null;

                    // Fauna tanpa status konservasi tidak boleh mendapat skor
                    // dari kata seperti "langka".
                    if ($faunaStatus !== null && in_array($faunaStatus, $statusKeys, true)) {
                        $skor++;
                        $alasan[] = 'status: '.($fauna['status_iucn'] ?? 'dilindungi');
                    }
                }
            }

            // Kelompok
            foreach ($kelompokSinonim as $kata => $kelompok) {
                if ($token === $kata && $fauna['kelompok'] === $kelompok) {
                    $skor++;
                    $alasan[] = 'kelompok: '.$kelompok;
                }
            }
        }

        return [$skor, $alasan];
    }

    // ==================================================================
    // INTERNAL: MESIN PYTHON RDFLib
    // ==================================================================

    /**
     * Jalankan adapter Python `scripts/rdf_semantic.py`.
     *
     * Dipakai untuk operasi yang membutuhkan RDFLib penuh (validasi OWL/XML).
     * Input dikirim via STDIN sebagai JSON; hasil dibaca dari STDOUT.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws RdfEngineException bila script hilang, timeout, gagal, atau JSON tidak valid.
     */
    protected function runPython(string $operation, array $input = []): array
    {
        $pythonBinary = (string) config('services.rdf.python_binary');
        $scriptPath = (string) config('services.rdf.script_path');

        if (! is_file($scriptPath)) {
            Log::error('RDF semantic engine script is missing.', ['script' => $scriptPath]);

            throw new RdfEngineException('RDF semantic engine is unavailable.');
        }

        $process = new Process([$pythonBinary, $scriptPath, $operation]);
        $process->setTimeout((float) config('services.rdf.timeout', 30));
        $process->setInput(json_encode([
            'dataset_path' => (string) config('services.rdf.dataset_path'),
            'ontology_path' => (string) config('services.rdf.ontology_path'),
            ...$input,
        ], JSON_THROW_ON_ERROR));

        try {
            $process->run();
        } catch (ProcessStartFailedException|ProcessTimedOutException $exception) {
            Log::error('RDF semantic engine could not complete its operation.', [
                'operation' => $operation,
                'exception' => $exception->getMessage(),
            ]);

            throw new RdfEngineException('RDF semantic engine is unavailable.', previous: $exception);
        }

        if (! $process->isSuccessful()) {
            Log::error('RDF semantic engine returned a failure.', [
                'operation' => $operation,
                'exit_code' => $process->getExitCode(),
                'error_output' => trim($process->getErrorOutput()),
            ]);

            throw new RdfEngineException('RDF semantic engine is unavailable.');
        }

        try {
            $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            Log::error('RDF semantic engine returned invalid JSON.', [
                'operation' => $operation,
                'exception' => $exception->getMessage(),
            ]);

            throw new RdfEngineException('RDF semantic engine returned an invalid response.', previous: $exception);
        }

        if (! is_array($result)) {
            Log::error('RDF semantic engine returned an unexpected response type.', ['operation' => $operation]);

            throw new RdfEngineException('RDF semantic engine returned an invalid response.');
        }

        return $result;
    }

    // ==================================================================
    // HELPERS
    // ==================================================================

    /**
     * Konversi CamelCase subject TTL ke slug kebab-case.
     *
     * "BettaAlbimarginata" → "betta-albimarginata"
     * "AonyxCinereus"     → "aonyx-cinereus"
     */
    protected function subjectToSlug(string $subject): string
    {
        // Sisipkan tanda hubung sebelum huruf kapital, lalu lowercase
        $kebab = preg_replace('/([A-Z])/', '-$1', $subject);

        return strtolower(ltrim($kebab, '-'));
    }

    /**
     * CamelCase → human readable dengan spasi.
     *
     * "HutanHujanTropis" → "Hutan Hujan Tropis"
     * "SungaiDanRawa"    → "Sungai dan Rawa"
     */
    protected function humanize(string $value): string
    {
        $humanized = trim(preg_replace('/([A-Z])/', ' $1', $value));

        // Selaraskan kata sambung dengan label Indonesia pada dataset
        // (misl. "Sungai dan Rawa", bukan "Sungai Dan Rawa").
        return (string) preg_replace_callback(
            '/\b(Dan|Atau|Di)\b/u',
            static fn (array $match): string => mb_strtolower($match[1]),
            $humanized,
        );
    }

    /**
     * Validasi URL gambar fauna. Mirip `validated_image_url()` pada adapter
     * RDFLib: URL kosong/cadangan, host tidak aman, atau sumber gambar yang
     * tidak terverifikasi diganti placeholder agar tidak dirender broken.
     */
    protected function validatedImageUrl(?string $value): string
    {
        if ($value === null) {
            return self::IMAGE_PLACEHOLDER;
        }

        $imageUrl = trim($value);
        if ($imageUrl === ''
            || str_contains(mb_strtolower($imageUrl), 'data-tidak-ada')
            || preg_match('/[\s\p{Cc}]/u', $imageUrl) === 1
            || preg_match('/%(?![0-9a-fA-F]{2})/', $imageUrl) === 1
        ) {
            return self::IMAGE_PLACEHOLDER;
        }

        $parts = parse_url($imageUrl);
        if ($parts === false || ! isset($parts['host'], $parts['scheme'])) {
            return self::IMAGE_PLACEHOLDER;
        }

        $path = $parts['path'] ?? '';
        if (! in_array(mb_strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || $path === ''
            || $path === '/'
            || str_ends_with($parts['host'].($parts['port'] ?? ''), ':')
        ) {
            return self::IMAGE_PLACEHOLDER;
        }

        $hostname = mb_strtolower(rtrim($parts['host'], '.'));
        if ($hostname === 'commons.wikimedia.org') {
            // Dataset menyimpan foto sebagai Special:FilePath (nama berkas), bukan
            // direct URL. Wikimedia mengalihkannya ke upload.wikimedia.org, jadi
            // terima hanya bentuk berkas gambar yang jelas.
            return $this->isCommonsFilePath($path, $parts['query'] ?? null)
                ? $imageUrl
                : self::IMAGE_PLACEHOLDER;
        }

        if ($hostname === 'upload.wikimedia.org') {
            $extension = mb_strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (! str_starts_with($path, '/wikipedia/commons/')
                || ! in_array($extension, self::WIKIMEDIA_IMAGE_EXTENSIONS, true)
            ) {
                return self::IMAGE_PLACEHOLDER;
            }
        } elseif ($hostname === 'wikimedia.org' || str_ends_with($hostname, '.wikimedia.org')) {
            return self::IMAGE_PLACEHOLDER;
        }

        return $imageUrl;
    }

    /**
     * Validasi path `commons.wikimedia.org/wiki/Special:FilePath/<Berkas>`.
     * Parameter query (mis. `width=800`) diabaikan saat menentukan ekstensi.
     */
    protected function isCommonsFilePath(string $path, ?string $query): bool
    {
        $prefix = '/wiki/Special:FilePath/';

        if (! str_starts_with($path, $prefix)) {
            return false;
        }

        $filename = rawurldecode(substr($path, strlen($prefix)));
        $filename = str_replace('_', ' ', $filename);
        $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return $filename !== ''
            && ! str_contains($filename, '/')
            && in_array($extension, self::WIKIMEDIA_IMAGE_EXTENSIONS, true);
    }

    /**
     * Periksa kata utuh pada field tampilan agar kata pendek tidak cocok
     * sebagai bagian kata lain (mis. "ray" di dalam "stingray").
     */
    protected function containsWord(string $text, string $word): bool
    {
        return preg_match(
            '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u',
            mb_strtolower($text),
        ) === 1;
    }

    /**
     * Cocokkan filter status terhadap key (`StatusKritis`) maupun label (`Kritis (CR)`).
     *
     * @param  array<int, string>  $selected
     */
    protected function matchesStatus(array $fauna, array $selected): bool
    {
        $values = array_filter([
            $fauna['status_iucn_key'] ?? null,
            $fauna['status_iucn'] ?? null,
        ]);

        foreach ($selected as $value) {
            if (in_array($value, $values, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Toleransi typo: satu kata pada nama lokal/nama ilmiah mirip dengan input (>= 75%).
     */
    protected function similarToName(array $fauna, string $query): bool
    {
        $words = preg_split('/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $names = mb_strtolower(($fauna['nama'] ?? '').' '.($fauna['nama_ilmiah'] ?? ''));
        $nameWords = preg_split('/[^a-z0-9]+/', $names, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            foreach ($nameWords as $nameWord) {
                similar_text($word, $nameWord, $percent);

                if ($percent >= 75) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Cocokkan filter terhadap key RDF maupun label yang ditampilkan (tanpa beda huruf besar/kecil).
     *
     * Contoh: `IkanDanKrustasea`, `Ikan dan Krustasea`, dan `Ikan` semuanya cocok.
     *
     * @param  array<int, string>  $keys
     * @param  array<int, string>  $labels
     * @param  array<int, string>  $selected
     */
    protected function matchesRelation(array $keys, array $labels, array $selected): bool
    {
        $haystack = array_map(
            fn ($value) => mb_strtolower((string) $value),
            array_merge($keys, $labels),
        );

        foreach ($selected as $value) {
            $needle = mb_strtolower((string) $value);

            foreach ($haystack as $candidate) {
                if ($candidate === $needle || str_contains($candidate, $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Konversi internal fauna array ke bentuk response publik API.
     * Hanya field yang aman dan relevan untuk ditampilkan ke client.
     */
    protected function toPublicFauna(array $fauna): array
    {
        return [
            'slug' => $fauna['slug'],
            'nama' => $fauna['nama'],
            'nama_ilmiah' => $fauna['nama_ilmiah'],
            'kelompok' => $fauna['kelompok'],
            'deskripsi' => $fauna['deskripsi'],
            'status_iucn' => $fauna['status_iucn'],
            'habitat' => $fauna['habitat'],
            'makanan' => $fauna['makanan'],
            'ancaman' => $fauna['ancaman'],
            'taksonomi' => $fauna['taksonomi'],
            'famili_key' => $fauna['famili_key'],
            'famili' => $fauna['famili'],
            'wilayah' => $fauna['wilayah'],
            'wilayah_observasi' => $fauna['wilayah_observasi'] ?? [],
            'lokasi' => $fauna['lokasi'] ?? [],
            'lokasi_key' => $fauna['lokasi_keys'] ?? [],
            'upaya_konservasi' => $fauna['upaya_konservasi'],
            'latitude' => $fauna['latitude'],
            'longitude' => $fauna['longitude'],
            'gambar' => $fauna['url_gambar'] ?? '/images/fauna-placeholder.svg',
            'url_sumber_foto' => $fauna['url_sumber_foto'] ?? null,
            'pencipta_foto' => $fauna['pencipta_foto'] ?? null,
            'lisensi_foto' => $fauna['lisensi_foto'] ?? null,
            'url_lisensi_foto' => $fauna['url_lisensi_foto'] ?? null,
            'url_iucn' => $fauna['url_iucn'],
            'wikidata' => $fauna['wikidata_uri'],
            'sumber' => array_values(array_filter([
                $fauna['url_iucn'] ?? null,
                $fauna['wikidata_uri'] ?? null,
                $fauna['url_sumber_foto'] ?? null,
            ])),
        ];
    }
}
