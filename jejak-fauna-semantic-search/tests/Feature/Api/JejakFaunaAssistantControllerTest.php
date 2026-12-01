<?php

namespace Tests\Feature\Api;

use App\Exceptions\SparqlUnavailableException;
use App\Services\SparqlService;
use Mockery\MockInterface;
use Tests\TestCase;

class JejakFaunaAssistantControllerTest extends TestCase
{
    public function test_valid_species_question_returns_knowledge_base_answer_and_sources(): void
    {
        $response = $this->postJson('/api/assistant', [
            'question' => 'Apa itu orangutan Kalimantan?',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'answered')
            ->assertJsonPath('matches.0.nama', 'Orangutan kalimantan')
            ->assertJsonPath('sources.0.name', 'Knowledge base Jejak Fauna');

        $this->assertStringContainsString('Spesies orang utan asli pulau Kalimantan', $response->json('answer'));
        $response->assertJsonFragment([
            'fauna' => 'Orangutan kalimantan',
            'name' => 'IUCN Red List',
            'url' => 'https://www.iucnredlist.org/species/17975/259043172',
        ]);
    }

    public function test_habitat_and_food_questions_use_fauna_properties(): void
    {
        $habitatResponse = $this->postJson('/api/assistant', [
            'question' => 'Di mana habitat bekantan?',
        ]);

        $habitatResponse->assertOk()
            ->assertJsonPath('status', 'answered')
            ->assertJsonPath('matches.0.nama', 'bekantan');
        $this->assertStringContainsString('Hutan Hujan Tropis', $habitatResponse->json('answer'));

        $foodResponse = $this->postJson('/api/assistant', [
            'question' => 'Apa makanan orangutan Kalimantan?',
        ]);

        $foodResponse->assertOk()
            ->assertJsonPath('status', 'answered')
            ->assertJsonPath('matches.0.nama', 'Orangutan kalimantan');
        $this->assertStringContainsString('Telur Burung', $foodResponse->json('answer'));
    }

    public function test_group_question_returns_fauna_classified_as_mammals(): void
    {
        $response = $this->postJson('/api/assistant', [
            'question' => 'Hewan apa saja yang termasuk mamalia?',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'answered')
            ->assertJsonFragment(['nama' => 'Banteng']);
    }

    public function test_empty_question_returns_422_validation_error(): void
    {
        $response = $this->postJson('/api/assistant', [
            'question' => '',
        ]);

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['question']]);
    }

    public function test_question_longer_than_500_characters_returns_422(): void
    {
        $response = $this->postJson('/api/assistant', [
            'question' => str_repeat('a', 501),
        ]);

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['question']]);
    }

    public function test_endemism_question_returns_polite_unsupported_response_without_searching(): void
    {
        $this->mock(SparqlService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('pencarianSemantik');
        });

        $response = $this->postJson('/api/assistant', [
            'question' => 'Apa saja fauna endemik Kalimantan?',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'unsupported');
        $this->assertStringContainsString('belum menyediakan data endemisme', $response->json('answer'));
    }

    public function test_unknown_fauna_returns_not_found_response(): void
    {
        $response = $this->postJson('/api/assistant', [
            'question' => 'Apa itu zzzfauna?',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'not_found')
            ->assertJsonPath('matches', []);
    }

    public function test_ambiguous_short_query_requests_clarification_without_unrelated_matches(): void
    {
        $this->mock(SparqlService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('pencarianSemantik');
        });

        $response = $this->postJson('/api/assistant', [
            'question' => 'hi',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'clarification')
            ->assertJsonPath('matches', [])
            ->assertJsonPath('sources', []);
    }

    public function test_semantic_engine_failure_returns_503_api_response(): void
    {
        $this->mock(SparqlService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('pencarianSemantik')
                ->once()
                ->andThrow(new SparqlUnavailableException('Fuseki failure'));
        });

        $response = $this->postJson('/api/assistant', [
            'question' => 'Di mana habitat bekantan?',
        ]);

        $response->assertServiceUnavailable()
            ->assertJsonPath('error', 'fuseki_unavailable');
    }
}
