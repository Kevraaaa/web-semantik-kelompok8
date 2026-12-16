<?php

namespace Tests\Feature;

use Tests\TestCase;

class RdfSemanticSearchTest extends TestCase
{
    public function test_exact_name_search_returns_fauna_from_rdf(): void
    {
        $response = $this->getJson('/api/fauna?query=Betta%20albimarginata&per_page=5');

        $response
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'betta-albimarginata');
    }

    public function test_name_search_finds_fauna_with_a_typographical_error(): void
    {
        $response = $this->getJson('/api/fauna?query=oranutan&per_page=5');

        $response
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'orangutan-kalimantan');
    }

    public function test_food_filter_matches_related_rdf_labels(): void
    {
        $response = $this->getJson('/api/fauna?makanan%5B%5D=Ikan&per_page=5');

        $response->assertOk();
        $this->assertGreaterThan(0, $response->json('meta.total'));
        $this->assertStringContainsString('ikan', mb_strtolower(implode(
            ' ',
            $response->json('data.0.makanan'),
        )));
    }

    public function test_conservation_status_filter_matches_the_ontology_status(): void
    {
        $response = $this->getJson('/api/fauna?status%5B%5D=Kritis%20%28CR%29&query=orangutan');

        $response
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status_iucn', 'Kritis (CR)');
    }

    public function test_habitat_filter_matches_the_rdf_relation_identifier(): void
    {
        $response = $this->getJson('/api/fauna?habitat%5B%5D=Hutan%20hujan%20tropis&query=orangutan');

        $response
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'orangutan-kalimantan');
    }

    public function test_filter_options_are_built_from_rdf_resources(): void
    {
        $response = $this->getJson('/api/fauna/filter-options');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['status', 'habitat', 'makanan', 'kelompok', 'ancaman'],
            ]);
        $this->assertNotEmpty($response->json('data.habitat'));
        $this->assertNotEmpty($response->json('data.makanan'));
    }

    public function test_taxonomically_verified_fauna_are_grouped_as_fish(): void
    {
        foreach ([
            'eusphyra-blochii',
            'leiocassis-rudicula',
            'pastinachus-solocirostris',
            'rhynchobatus-springeri',
        ] as $slug) {
            $this->getJson("/api/fauna/{$slug}")
                ->assertOk()
                ->assertJsonPath('data.kelompok', 'Ikan');
        }
    }

    public function test_invertebrate_fauna_have_explicit_ontology_groups(): void
    {
        foreach ([
            'Adeleana forcarti' => 'Krustasea',
            'Amphicnemis mariae' => 'Serangga',
            'Elongaria trompi' => 'Moluska',
            'Holothuria lessoni' => 'Echinodermata',
        ] as $scientificName => $group) {
            $this->getJson('/api/fauna?query='.urlencode($scientificName).'&per_page=1')
                ->assertOk()
                ->assertJsonPath('data.0.kelompok', $group);
        }
    }

    public function test_ansonialatidisca_has_verified_photo_attribution(): void
    {
        $this->getJson('/api/fauna?query=Ansonia%20latidisca&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.0.gambar', 'https://inaturalist-open-data.s3.amazonaws.com/photos/61904513/medium.jpeg')
            ->assertJsonPath('data.0.url_sumber_foto', 'https://www.inaturalist.org/photos/61904513')
            ->assertJsonPath('data.0.pencipta_foto', 'Ben Tsai蔡維哲')
            ->assertJsonPath('data.0.lisensi_foto', 'CC BY-NC');
    }

    public function test_verified_inaturalist_photos_include_source_creator_and_license(): void
    {
        $photos = [
            'Batagur borneoensis' => ['80726313', 'jpg', 'CC BY-SA'],
            'Betta albimarginata' => ['100161604', 'jpg', 'CC BY-SA'],
            'Petinomys genibarbis' => ['56695405', 'jpg', 'CC BY-NC'],
            'Scleropages formosus' => ['427041515', 'jpeg', 'CC BY-NC'],
            'Urogymnus polylepis' => ['10820112', 'jpg', 'CC BY-SA'],
            'Barbourula kalimantanensis' => ['410956311', 'jpg', 'CC BY-NC', 'Lars Fehlandt'],
            'Betta foerschi' => ['754873027', 'jpg', 'CC BY-NC-SA', 'Aiman Azmi'],
            'Crocodylus siamensis' => ['425753930', 'png', 'CC BY', 'James Hunt'],
            'Holothuria lessoni' => ['117068477', 'jpg', 'CC BY-NC', 'Mon Galloway'],
            'Kottelatlimia pristes' => ['181940022', 'jpg', 'CC BY-NC', 'Ganjar Cahyadi'],
            'Leptobrachella marmorata' => ['418428701', 'jpeg', 'CC BY-NC', 'Amaël Borzée'],
            'Petinomys setosus' => ['188705882', 'jpeg', 'CC BY-NC', 'BioM_Akekachoke.B'],
            'Parosphromenus linkei' => ['771882478', 'jpg', 'CC BY-NC-SA', 'Aiman Azmi'],
            'Ramphiculus jambu' => ['12418309', 'jpg', 'CC BY-NC', 'David Tan'],
        ];

        foreach ($photos as $scientificName => $photo) {
            [$photoId, $extension, $license] = $photo;
            $response = $this->getJson('/api/fauna?query='.urlencode($scientificName).'&per_page=1')
                ->assertOk()
                ->assertJsonPath('data.0.gambar', "https://inaturalist-open-data.s3.amazonaws.com/photos/{$photoId}/medium.{$extension}")
                ->assertJsonPath('data.0.url_sumber_foto', "https://www.inaturalist.org/photos/{$photoId}")
                ->assertJsonPath('data.0.lisensi_foto', $license);

            if (isset($photo[3])) {
                $response->assertJsonPath('data.0.pencipta_foto', $photo[3]);
            }
        }
    }

    public function test_leiocassis_conservation_status_matches_iucn_assessment(): void
    {
        $response = $this->getJson('/api/fauna?query=Leiocassis%20rudicula&per_page=1');

        $response
            ->assertOk()
            ->assertJsonPath('data.0.status_iucn', 'Terancam (EN)');
    }

    public function test_fauna_without_wgs84_data_has_no_generated_coordinates(): void
    {
        $response = $this->getJson('/api/fauna?query=orangutan&per_page=1');

        $response
            ->assertOk()
            ->assertJsonPath('data.0.latitude', null)
            ->assertJsonPath('data.0.longitude', null);
    }

    public function test_semantic_search_matches_habitat_and_food_relations(): void
    {
        $habitatResponse = $this->postJson('/api/pencarian-semantik', [
            'kalimat' => 'fauna yang hidup di hutan hujan tropis',
        ]);
        $foodResponse = $this->postJson('/api/pencarian-semantik', [
            'kalimat' => 'fauna pemakan ikan',
        ]);

        $habitatResponse->assertOk();
        $foodResponse->assertOk();
        $this->assertNotEmpty($habitatResponse->json('data'));
        $this->assertNotEmpty($foodResponse->json('data'));
        $this->assertStringContainsString(
            'habitat:',
            implode(' ', $habitatResponse->json('data.0.alasan_kecocokan')),
        );
        $this->assertStringContainsString(
            'makanan:',
            implode(' ', $foodResponse->json('data.0.alasan_kecocokan')),
        );
    }

    public function test_fauna_detail_and_recommendations_use_rdf_relations(): void
    {
        $detailResponse = $this->getJson('/api/fauna/orangutan-kalimantan');
        $recommendationResponse = $this->getJson('/api/fauna/orangutan-kalimantan/rekomendasi');

        $detailResponse
            ->assertOk()
            ->assertJsonPath('data.nama_ilmiah', 'Pongo pygmaeus');
        $this->assertNotEmpty($detailResponse->json('data.habitat'));
        $this->assertNotEmpty($detailResponse->json('data.makanan'));
        $this->assertNotEmpty($detailResponse->json('data.wilayah'));
        $this->assertNotEmpty($detailResponse->json('data.sumber'));

        $recommendationResponse->assertOk();
        $this->assertNotEmpty($recommendationResponse->json('data'));
        $this->assertNotSame(
            'orangutan-kalimantan',
            $recommendationResponse->json('data.0.slug'),
        );
    }

    public function test_knowledge_graph_returns_filtered_rdf_edges(): void
    {
        $response = $this->getJson('/api/knowledge-graph?relasi%5B%5D=hidupDi&limit=5');

        $response->assertOk();
        $this->assertNotEmpty($response->json('nodes'));
        $this->assertNotEmpty($response->json('edges'));
        $this->assertSame(
            ['hidupDi'],
            array_values(array_unique(array_column($response->json('edges'), 'type'))),
        );
    }

    public function test_ontology_validation_reports_rdf_and_owl_vocabulary(): void
    {
        $response = $this->getJson('/api/ontology/validation');

        $response
            ->assertOk()
            ->assertJsonPath('data.triple_count', 4637)
            ->assertJsonPath('data.vocabulary.namespace_matches', true);
        $this->assertNotEmpty($response->json('data.classes.used'));
        $this->assertNotEmpty($response->json('data.properties.used'));
        foreach (['Echinodermata', 'Krustasea', 'Moluska', 'Serangga'] as $group) {
            $this->assertContains($group, $response->json('data.classes.used'));
        }
        $this->assertSame([], $response->json('data.errors'));
        $this->assertNotEmpty($response->json('data.warnings'));
    }

    public function test_empty_turtle_dataset_returns_empty_results_and_a_validation_warning(): void
    {
        $emptyDataset = tempnam(sys_get_temp_dir(), 'jejak-fauna-empty-');
        file_put_contents($emptyDataset, '');

        try {
            config(['services.rdf.dataset_path' => $emptyDataset]);

            $searchResponse = $this->postJson('/api/pencarian-semantik', [
                'kalimat' => 'fauna hutan',
            ]);
            $validationResponse = $this->getJson('/api/ontology/validation');

            $searchResponse->assertOk()->assertExactJson(['data' => []]);
            $validationResponse
                ->assertOk()
                ->assertJsonPath('data.triple_count', 0);
            $this->assertNotEmpty($validationResponse->json('data.warnings'));
        } finally {
            unlink($emptyDataset);
        }
    }

    public function test_validator_reports_domain_range_datatype_and_vocabulary_errors(): void
    {
        $dataset = tempnam(sys_get_temp_dir(), 'jejak-fauna-invalid-');
        file_put_contents($dataset, <<<'TURTLE'
@prefix jf: <https://jejakfauna.org/ontology#> .
@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .

jf:HabitatSubject a jf:Habitat ;
    jf:mempunyaiHabitat jf:StatusSubject ;
    jf:deskripsi "not a string datatype"^^xsd:anyURI ;
    jf:propertiTidakDikenal "value" .

jf:StatusSubject a jf:StatusKonservasi .
TURTLE);

        try {
            config(['services.rdf.dataset_path' => $dataset]);

            $response = $this->getJson('/api/ontology/validation');

            $response
                ->assertOk()
                ->assertJsonPath('data.properties.undefined.0', 'propertiTidakDikenal');
            $errors = implode(' ', $response->json('data.errors'));
            $this->assertStringContainsString('Domain integrity check failed for mempunyaiHabitat', $errors);
            $this->assertStringContainsString('Range integrity check failed for mempunyaiHabitat', $errors);
            $this->assertStringContainsString('Datatype mismatch for deskripsi', $errors);
        } finally {
            unlink($dataset);
        }
    }

    public function test_multiple_domain_and_range_declarations_are_checked_conjunctively(): void
    {
        $dataset = tempnam(sys_get_temp_dir(), 'jejak-fauna-domain-range-');
        $ontology = $this->createMultipleDomainRangeOntology();
        file_put_contents($dataset, <<<'TURTLE'
@prefix jf: <https://jejakfauna.org/ontology#> .

jf:PartialSubject a jf:DomainOne ;
    jf:related jf:PartialTarget .
jf:PartialTarget a jf:RangeOne .

jf:CompleteSubject a jf:DomainOne, jf:DomainTwo ;
    jf:related jf:CompleteTarget .
jf:CompleteTarget a jf:RangeOne, jf:RangeTwo .

jf:BlankNodeSubject a jf:DomainOne, jf:DomainTwo ;
    jf:related _:PartialBlankTarget, _:CompleteBlankTarget .
_:PartialBlankTarget a jf:RangeOne .
_:CompleteBlankTarget a jf:RangeOne, jf:RangeTwo .
TURTLE);

        try {
            config([
                'services.rdf.dataset_path' => $dataset,
                'services.rdf.ontology_path' => $ontology,
            ]);

            $response = $this->getJson('/api/ontology/validation');

            $response->assertOk();
            $errors = implode(' ', $response->json('data.errors'));
            $this->assertStringContainsString(
                'Domain integrity check failed for related on PartialSubject',
                $errors,
            );
            $this->assertStringContainsString(
                'Range integrity check failed for related target PartialTarget',
                $errors,
            );
            $this->assertSame(2, substr_count($errors, 'Range integrity check failed for related target'));
            $this->assertSame(2, $response->json('data.valid_count'));
        } finally {
            unlink($dataset);
            unlink($ontology);
        }
    }

    public function test_object_property_rejects_literal_objects(): void
    {
        $dataset = tempnam(sys_get_temp_dir(), 'jejak-fauna-object-literal-');
        $ontology = $this->createMultipleDomainRangeOntology();
        file_put_contents($dataset, <<<'TURTLE'
@prefix jf: <https://jejakfauna.org/ontology#> .

jf:LiteralSubject a jf:DomainOne, jf:DomainTwo ;
    jf:related "not a resource" .
TURTLE);

        try {
            config([
                'services.rdf.dataset_path' => $dataset,
                'services.rdf.ontology_path' => $ontology,
            ]);

            $response = $this->getJson('/api/ontology/validation');

            $response->assertOk();
            $this->assertStringContainsString(
                'Object-property integrity check failed for related',
                implode(' ', $response->json('data.errors')),
            );
            $this->assertSame(0, $response->json('data.valid_count'));
        } finally {
            unlink($dataset);
            unlink($ontology);
        }
    }

    public function test_catalog_uses_local_parser_when_python_engine_is_unavailable(): void
    {
        // Katalog fauna dijalankan oleh parser Turtle lokal dan tidak bergantung
        // pada mesin RDFLib. Mesin Python hanya dipakai untuk validasi OWL/XML,
        // sehingga runtime Python yang hilang tidak boleh mematikan /api/fauna.
        config(['services.rdf.python_binary' => 'jejak-fauna-python-not-installed']);

        $response = $this->getJson('/api/fauna');

        $response
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['page', 'per_page', 'total']]);

        $this->assertGreaterThan(0, $response->json('meta.total'));
    }

    private function createMultipleDomainRangeOntology(): string
    {
        $ontology = tempnam(sys_get_temp_dir(), 'jejak-fauna-test-ontology-');
        file_put_contents($ontology, <<<'OWL'
<?xml version="1.0"?>
<Ontology xmlns="http://www.w3.org/2002/07/owl#" xml:base="https://jejakfauna.org/ontology#">
    <Prefix name="jf" IRI="https://jejakfauna.org/ontology#"/>
    <Declaration><Class abbreviatedIRI="jf:DomainOne"/></Declaration>
    <Declaration><Class abbreviatedIRI="jf:DomainTwo"/></Declaration>
    <Declaration><Class abbreviatedIRI="jf:RangeOne"/></Declaration>
    <Declaration><Class abbreviatedIRI="jf:RangeTwo"/></Declaration>
    <Declaration><ObjectProperty abbreviatedIRI="jf:related"/></Declaration>
    <ObjectPropertyDomain>
        <ObjectProperty abbreviatedIRI="jf:related"/>
        <Class abbreviatedIRI="jf:DomainOne"/>
    </ObjectPropertyDomain>
    <ObjectPropertyDomain>
        <ObjectProperty abbreviatedIRI="jf:related"/>
        <Class abbreviatedIRI="jf:DomainTwo"/>
    </ObjectPropertyDomain>
    <ObjectPropertyRange>
        <ObjectProperty abbreviatedIRI="jf:related"/>
        <Class abbreviatedIRI="jf:RangeOne"/>
    </ObjectPropertyRange>
    <ObjectPropertyRange>
        <ObjectProperty abbreviatedIRI="jf:related"/>
        <Class abbreviatedIRI="jf:RangeTwo"/>
    </ObjectPropertyRange>
</Ontology>
OWL);

        return $ontology;
    }
}
