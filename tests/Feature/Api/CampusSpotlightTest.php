<?php

namespace Tests\Feature\Api;

use App\Enums\PublicationStatus;
use App\Models\Cohort;
use App\Models\Offering;
use App\Models\Page;
use App\Models\Place;
use App\Models\Program;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bloc « Campus à la une » : le campus de Dakar (ou un autre) présenté en grand, avec ses formations. */
class CampusSpotlightTest extends TestCase
{
    use RefreshDatabase;

    private function publish(string $slug, array $blocks): void
    {
        Page::create(['title' => 'Essai', 'slug' => $slug, 'type' => 'free', 'draft_blocks' => $blocks])->publish();
    }

    private function campus(string $city, array $extra = []): Place
    {
        return Place::create(['name' => "EMSI {$city}", 'kind' => 'campus', 'city' => $city, 'status' => PublicationStatus::PUBLISHED, ...$extra]);
    }

    public function test_spotlight_shows_the_campus_its_page_and_its_programs(): void
    {
        $dakar = $this->campus('Dakar', [
            'tagline' => 'Au cœur du Grand Théâtre National', 'highlights' => ['Les plateaux du Grand Théâtre'], 'position' => 0,
        ]);
        $saintLouis = $this->campus('Saint-Louis', ['position' => 1]);
        $sound = Program::factory()->create(['title' => 'Son live', 'slug' => 'son-live']);
        $sound->campuses()->attach($dakar->id);
        Offering::factory()->for(Cohort::factory()->for($sound))->create();
        $light = Program::factory()->create(['title' => 'Lumière', 'slug' => 'lumiere']);
        $light->campuses()->attach($saintLouis->id);
        Offering::factory()->for(Cohort::factory()->for($light))->create();

        $this->publish('emsi/dakar', [['type' => 'campus_programs', 'data' => ['campus_id' => $dakar->id]]]);
        $this->publish('essai', [['type' => 'campus_spotlight', 'data' => [
            'campus_id' => $dakar->id, 'eyebrow' => 'Campus à la une', 'title' => null, 'show_programs' => true,
            'facts' => [['value' => '154 m²', 'label' => 'de studio']], 'image' => 'pages/grand-theatre.jpg', 'image_alt' => 'Le Grand Théâtre',
        ]]]);

        $this->getJson('/api/v1/public/pages/essai')->assertOk()
            ->assertJsonPath('data.blocks.0.type', 'campus_spotlight')
            ->assertJsonPath('data.blocks.0.data.campus.city', 'Dakar')
            ->assertJsonPath('data.blocks.0.data.campus.tagline', 'Au cœur du Grand Théâtre National')
            ->assertJsonPath('data.blocks.0.data.campus.highlights.0', 'Les plateaux du Grand Théâtre')
            ->assertJsonPath('data.blocks.0.data.campus.pageUrl', '/emsi/dakar')
            ->assertJsonPath('data.blocks.0.data.facts.0.value', '154 m²')
            ->assertJsonPath('data.blocks.0.data.image.alt', 'Le Grand Théâtre')
            ->assertJsonCount(1, 'data.blocks.0.data.programs')
            ->assertJsonPath('data.blocks.0.data.programs.0', ['title' => 'Son live', 'slug' => 'son-live']);
    }

    public function test_programs_can_be_hidden_and_an_unknown_campus_shows_nothing(): void
    {
        $dakar = $this->campus('Dakar');
        $this->publish('essai', [
            ['type' => 'campus_spotlight', 'data' => ['campus_id' => $dakar->id, 'show_programs' => false]],
            ['type' => 'campus_spotlight', 'data' => ['campus_id' => 9999]],
        ]);

        $this->getJson('/api/v1/public/pages/essai')->assertOk()
            ->assertJsonPath('data.blocks.0.data.campus.city', 'Dakar')
            ->assertJsonPath('data.blocks.0.data.programs', [])
            ->assertJsonPath('data.blocks.1.data.campus', null);
    }
}
