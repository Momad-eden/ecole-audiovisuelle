<?php

namespace Tests\Feature\Api;

use App\Models\News;
use App\Models\Page;
use App\Models\Program;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Contrat entre l'API et le site Next.js : les champs que frontend/src/lib/types.ts attend sont bien servis.
 * Si un test échoue après un changement d'API, mettre à jour les types du site dans le même commit.
 */
class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    private const IMAGE_OR_NULL = ['url', 'alt'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->artisan('emsi:site-v4', ['--home' => true])->assertSuccessful();
    }

    public function test_site_matches_the_site_type(): void
    {
        $this->getJson('/api/v1/public/site')->assertOk()->assertJsonStructure(['data' => [
            'settings' => ['schoolName', 'description', 'logo', 'phone', 'whatsapp', 'email', 'address', 'openingHours', 'mapUrl', 'seoTitle', 'seoDescription', 'social'],
            'menus' => ['main', 'footer', 'legal'],
            'domains', 'rooms', 'hasSchoolPrograms',
            'places' => ['*' => ['id', 'name', 'slug', 'kind', 'city', 'address', 'phone', 'whatsapp', 'email', 'mapUrl', 'openingHours', 'tagline', 'description', 'highlights', 'image']],
        ]]);
    }

    public function test_pages_match_the_page_type_and_every_block_has_an_id_a_type_and_data(): void
    {
        foreach (Page::published()->pluck('slug') as $slug) {
            $response = $this->getJson("/api/v1/public/pages/{$slug}")->assertOk()->assertJsonStructure(['data' => [
                'title', 'slug', 'type', 'domain', 'seo', 'updatedAt', 'locale', 'contentLocale', 'alternates' => ['fr', 'en'],
                'blocks' => ['*' => ['id', 'type', 'data']],
            ]]);
            $this->assertIsArray($response->json('data.blocks'), "page {$slug}");
        }
    }

    public function test_programs_and_offerings_match_their_types(): void
    {
        $this->assertGreaterThan(0, Program::published()->count(), 'le jeu de démonstration doit contenir des formations');
        $program = ['id', 'title', 'slug', 'audience', 'kind', 'kindLabel', 'levelLabel', 'durationLabel', 'summary', 'cover'];

        $this->getJson('/api/v1/public/programs')->assertOk()->assertJsonStructure(['data' => ['*' => $program]]);
        $slug = Program::published()->value('slug');
        $this->getJson("/api/v1/public/programs/{$slug}")->assertOk()
            ->assertJsonStructure(['data' => [...$program, 'description', 'skills', 'outcomes', 'prerequisites', 'equipment', 'seo', 'acceptsApplications', 'cohorts']]);
        $this->getJson('/api/v1/public/offerings')->assertOk()->assertJsonStructure(['data' => ['*' => [
            'id', 'label', 'capacity', 'feeAmount', 'registrationFeeAmount', 'fundingMode', 'fundingLabel', 'campusIds', 'isOpen', 'audience',
        ]]]);
    }

    public function test_news_list_is_paginated_like_the_paginated_type(): void
    {
        News::create(['title' => 'Portes ouvertes', 'excerpt' => 'Venez visiter le campus.', 'content' => 'x', 'is_published' => true, 'published_at' => now()->subDay()]);

        $this->getJson('/api/v1/public/news?page=1')->assertOk()->assertJsonStructure([
            'data' => ['*' => ['id', 'title', 'slug', 'excerpt', 'image', 'publishedAt']],
            'meta' => ['current_page', 'last_page', 'total', 'per_page'],
        ]);
    }
}
