<?php

namespace Tests\Feature\Api;

use App\Services\SparqlService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FusekiApiTest extends TestCase
{
    private const ENDPOINT = 'http://localhost:3030/jejak-fauna/query';

    public function test_fuseki_success_returns_fauna_from_valid_sparql_json(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::response($this->faunaSparqlResponse()),
        ]);

        $response = $this->getJson('/api/fauna');

        $response
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'fauna-uji')
            ->assertJsonPath('data.0.nama', 'Fauna Uji')
            ->assertJsonPath('data.0.habitat.0', 'Hutan Hujan Tropis');

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === self::ENDPOINT
                && str_contains($request->data()['query'], 'SELECT ?subject ?predicate ?object');
        });
        Http::assertSentCount(1);
    }

    public function test_fuseki_health_returns_200_with_safe_status(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::response([
                'results' => [
                    'bindings' => [
                        ['health' => ['type' => 'literal', 'value' => '1']],
                    ],
                ],
            ]),
        ]);

        $response = $this->getJson('/api/fuseki/health');

        $response
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'ok']]);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === self::ENDPOINT
                && str_contains($request->data()['query'], 'SELECT (1 AS ?health)');
        });
        Http::assertSentCount(1);
    }

    public function test_fuseki_connection_failure_returns_503_without_local_fallback(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::failedConnection('Connection refused'),
        ]);

        $this->getJson('/api/fauna')
            ->assertServiceUnavailable()
            ->assertExactJson([
                'message' => 'SPARQL service tidak tersedia.',
                'error' => 'fuseki_unavailable',
            ]);

        Http::assertSentCount(1);
    }

    public function test_fuseki_timeout_returns_503(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::failedConnection('cURL error 28: Operation timed out'),
        ]);

        $this->getJson('/api/fuseki/health')
            ->assertServiceUnavailable()
            ->assertExactJson([
                'message' => 'SPARQL service tidak tersedia.',
                'error' => 'fuseki_unavailable',
            ]);

        Http::assertSentCount(1);
    }

    public function test_fuseki_malformed_json_returns_503(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::response('{bad-json', 200, [
                'Content-Type' => 'application/json',
            ]),
        ]);

        $this->getJson('/api/fuseki/health')
            ->assertServiceUnavailable()
            ->assertExactJson([
                'message' => 'SPARQL service tidak tersedia.',
                'error' => 'fuseki_unavailable',
            ]);

        Http::assertSentCount(1);
    }

    public function test_fuseki_http_error_returns_503(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::response(['message' => 'bad request'], 500),
        ]);

        $this->getJson('/api/fuseki/health')
            ->assertServiceUnavailable()
            ->assertExactJson([
                'message' => 'SPARQL service tidak tersedia.',
                'error' => 'fuseki_unavailable',
            ]);

        Http::assertSentCount(1);
    }

    public function test_fuseki_exact_name_search_returns_exact_mode(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::sequence()
                ->push($this->faunaSparqlResponse())
                ->push($this->textSearchResponse('Fauna Uji')),
        ]);

        $result = app(SparqlService::class)->listFauna(
            filters: ['query' => 'Fauna Uji'],
            page: 1,
            perPage: 12,
        );

        $this->assertSame('exact', $result['meta']['search_mode']);
        $this->assertSame('fauna-uji', $result['data'][0]['slug']);
        Http::assertSentCount(2);
    }

    public function test_fuseki_partial_name_search_returns_partial_mode(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::sequence()
                ->push($this->faunaSparqlResponse())
                ->push($this->textSearchResponse('Fauna Uji Kecil')),
        ]);

        $result = app(SparqlService::class)->listFauna(
            filters: ['query' => 'Fauna Uji'],
            page: 1,
            perPage: 12,
        );

        $this->assertSame('partial', $result['meta']['search_mode']);
        $this->assertSame('fauna-uji', $result['data'][0]['slug']);
        Http::assertSentCount(2);
    }

    public function test_fuseki_typo_search_returns_fuzzy_suggestions(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::sequence()
                ->push($this->faunaSparqlResponse())
                ->push($this->emptySparqlResponse())
                ->push($this->nameSearchResponse('Fauna Uji')),
        ]);

        $result = app(SparqlService::class)->listFauna(
            filters: ['query' => 'Fauna Uj'],
            page: 1,
            perPage: 12,
        );

        $this->assertSame('fuzzy', $result['meta']['search_mode']);
        $this->assertSame('fauna-uji', $result['data'][0]['slug']);
        $this->assertSame('fauna-uji', $result['meta']['suggestions'][0]['slug']);
        Http::assertSentCount(3);
    }

    public function test_fuseki_search_escapes_user_input_before_sparql_query(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::sequence()
                ->push($this->faunaSparqlResponse())
                ->push($this->emptySparqlResponse())
                ->push($this->emptySparqlResponse()),
        ]);

        $result = app(SparqlService::class)->listFauna(
            filters: ['query' => 'Fauna Uji" } DELETE'],
            page: 1,
            perPage: 12,
        );

        $this->assertSame([], $result['data']);
        Http::assertSent(function (Request $request): bool {
            $query = $request->data()['query'];

            return str_contains($query, 'fauna uji\\" } delete');
        });
        Http::assertSentCount(3);
    }

    public function test_fuseki_semantic_search_uses_rdf_relation_query(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::sequence()
                ->push($this->faunaSparqlResponse())
                ->push($this->semanticSearchResponse()),
        ]);

        $result = app(SparqlService::class)->pencarianSemantik('fauna hutan');

        $this->assertSame('fauna-uji', $result['data'][0]['fauna']['slug']);
        $this->assertStringContainsString(
            'habitat:',
            implode(' ', $result['data'][0]['alasan_kecocokan']),
        );
        Http::assertSent(function (Request $request): bool {
            return str_contains($request->data()['query'], 'jf:mempunyaiHabitat')
                && str_contains($request->data()['query'], 'jf:HutanHujanTropis');
        });
        Http::assertSentCount(2);
    }

    public function test_fuseki_recommendations_use_shared_rdf_relations_and_reasons(): void
    {
        $this->configureFuseki();
        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT => Http::sequence()
                ->push($this->twoFaunaSparqlResponse())
                ->push($this->recommendationResponse()),
        ]);

        $result = app(SparqlService::class)->getRekomendasiBySlug(
            slug: 'fauna-uji',
            limit: 6,
        );

        $this->assertSame('fauna-serupa', $result['data'][0]['slug']);
        $this->assertContains(
            'habitat: Hutan Hujan Tropis',
            $result['data'][0]['alasan_rekomendasi'],
        );
        Http::assertSent(function (Request $request): bool {
            return str_contains($request->data()['query'], 'jf:mempunyaiHabitat')
                && str_contains($request->data()['query'], 'BIND(<https://jejakfauna.org/ontology#FaunaUji>');
        });
        Http::assertSentCount(2);
    }

    private function configureFuseki(): void
    {
        config([
            'services.fuseki.enabled' => true,
            'services.fuseki.url' => 'http://localhost:3030',
            'services.fuseki.dataset' => 'jejak-fauna',
            'services.fuseki.query_endpoint' => '/query',
            'services.fuseki.timeout' => 10,
        ]);
    }

    private function faunaSparqlResponse(): array
    {
        $subject = 'https://jejakfauna.org/fauna#FaunaUji';

        return [
            'results' => [
                'bindings' => [
                    $this->binding($subject, 'rdf:type', 'jf:Fauna'),
                    $this->binding($subject, 'jf:namaLokal', 'Fauna Uji'),
                    $this->binding($subject, 'jf:namaIlmiah', 'Testus uji'),
                    $this->binding($subject, 'jf:mempunyaiHabitat', 'jf:HutanHujanTropis'),
                ],
            ],
        ];
    }

    private function emptySparqlResponse(): array
    {
        return [
            'results' => [
                'bindings' => [],
            ],
        ];
    }

    private function textSearchResponse(string $name): array
    {
        return [
            'results' => [
                'bindings' => [
                    [
                        'subject' => [
                            'type' => 'uri',
                            'value' => 'https://jejakfauna.org/ontology#FaunaUji',
                        ],
                        'name' => [
                            'type' => 'literal',
                            'value' => $name,
                        ],
                    ],
                ],
            ],
        ];
    }

    private function nameSearchResponse(string $name): array
    {
        return $this->textSearchResponse($name);
    }

    private function semanticSearchResponse(): array
    {
        return [
            'results' => [
                'bindings' => [
                    [
                        'fauna' => [
                            'type' => 'uri',
                            'value' => 'https://jejakfauna.org/ontology#FaunaUji',
                        ],
                        'relation' => [
                            'type' => 'literal',
                            'value' => 'habitat',
                        ],
                        'concept' => [
                            'type' => 'uri',
                            'value' => 'https://jejakfauna.org/ontology#HutanHujanTropis',
                        ],
                    ],
                ],
            ],
        ];
    }

    private function recommendationResponse(): array
    {
        return [
            'results' => [
                'bindings' => [
                    [
                        'candidate' => [
                            'type' => 'uri',
                            'value' => 'https://jejakfauna.org/ontology#FaunaSerupa',
                        ],
                        'relation' => [
                            'type' => 'literal',
                            'value' => 'habitat',
                        ],
                        'concept' => [
                            'type' => 'uri',
                            'value' => 'https://jejakfauna.org/ontology#HutanHujanTropis',
                        ],
                    ],
                ],
            ],
        ];
    }

    private function twoFaunaSparqlResponse(): array
    {
        $subject = 'https://jejakfauna.org/ontology#FaunaUji';
        $candidate = 'https://jejakfauna.org/ontology#FaunaSerupa';

        return [
            'results' => [
                'bindings' => [
                    $this->binding($subject, 'rdf:type', 'jf:Fauna'),
                    $this->binding($subject, 'jf:namaLokal', 'Fauna Uji'),
                    $this->binding($subject, 'jf:namaIlmiah', 'Testus uji'),
                    $this->binding($subject, 'jf:mempunyaiHabitat', 'jf:HutanHujanTropis'),
                    $this->binding($candidate, 'rdf:type', 'jf:Fauna'),
                    $this->binding($candidate, 'jf:namaLokal', 'Fauna Serupa'),
                    $this->binding($candidate, 'jf:namaIlmiah', 'Testus serupa'),
                    $this->binding($candidate, 'jf:mempunyaiHabitat', 'jf:HutanHujanTropis'),
                ],
            ],
        ];
    }

    private function binding(string $subject, string $predicate, string $object): array
    {
        $predicateValue = $predicate === 'rdf:type'
            ? 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type'
            : 'https://jejakfauna.org/ontology#'.substr($predicate, 3);
        $objectValue = str_starts_with($object, 'jf:')
            ? 'https://jejakfauna.org/ontology#'.substr($object, 3)
            : $object;

        return [
            'subject' => ['type' => 'uri', 'value' => $subject],
            'predicate' => ['type' => 'uri', 'value' => $predicateValue],
            'object' => str_starts_with($object, 'jf:')
                ? ['type' => 'uri', 'value' => $objectValue]
                : ['type' => 'literal', 'value' => $objectValue],
        ];
    }
}
