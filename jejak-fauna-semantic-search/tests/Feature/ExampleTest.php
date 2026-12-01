<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_public_pages_render_without_backend_services(): void
    {
        $paths = [
            '/eksplorasi',
            '/eksplorasi/orangutan-kalimantan',
            '/peta',
            '/knowledge-graph',
            '/masuk',
            '/daftar',
        ];

        foreach ($paths as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_public_discovery_report_form_is_removed(): void
    {
        $this->get('/lapor')->assertNotFound();
    }

    public function test_comparison_page_returns_404_after_feature_removal(): void
    {
        $this->get('/bandingkan')->assertNotFound();
    }
}
