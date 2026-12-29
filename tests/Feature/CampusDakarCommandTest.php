<?php

namespace Tests\Feature;

use App\Enums\PublicationStatus;
use App\Models\Page;
use App\Models\Place;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** emsi:campus-dakar : brouillons de la page du campus et de l'accueil ; la version en ligne ne bouge pas. */
class CampusDakarCommandTest extends TestCase
{
    use RefreshDatabase;

    private Place $dakar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dakar = Place::create(['name' => 'EMSI Dakar', 'slug' => 'emsi-dakar', 'kind' => 'campus', 'city' => 'Dakar', 'code' => 'DKR', 'status' => PublicationStatus::PUBLISHED]);
        Place::create(['name' => 'EMSI Saint-Louis', 'kind' => 'campus', 'city' => 'Saint-Louis', 'status' => PublicationStatus::PUBLISHED, 'position' => 1]);

        $this->publish('accueil', [['type' => 'hero', 'data' => ['title' => 'Accueil']], ['type' => 'domains', 'data' => ['panels' => []]], ['type' => 'news', 'data' => []]]);
        $this->publish('emsi', [
            ['type' => 'equipment', 'data' => ['title' => 'Sur quoi vous vous formez', 'groups' => []]],
            ['type' => 'rooms', 'data' => ['title' => 'Choisissez votre univers']],
            ['type' => 'artworks', 'data' => ['title' => 'Réalisations', 'source' => 'latest', 'limit' => 6]],
        ]);
        $this->publish('emsi/dakar', [
            ['type' => 'hero', 'data' => ['title' => 'Campus de Dakar', 'layout' => 'compact', 'subtitle' => 'À compléter : présentez le campus.']],
            ['type' => 'campus_programs', 'data' => ['title' => 'Les formations à Dakar', 'campus_id' => $this->dakar->id]],
            ['type' => 'venue', 'data' => ['title' => 'Au cœur du Grand Théâtre', 'facts' => [['value' => '154 m²', 'label' => 'de studio']]]],
            ['type' => 'partners', 'data' => ['title' => 'Nos partenaires']],
        ]);
    }

    private function publish(string $slug, array $blocks): void
    {
        Page::create(['title' => ucfirst($slug), 'slug' => $slug, 'type' => 'free', 'draft_blocks' => $blocks])->publish();
    }

    public function test_it_prepares_drafts_and_leaves_the_live_site_untouched(): void
    {
        $liveDakar = Page::where('slug', 'emsi/dakar')->value('blocks');
        $liveHome = Page::where('slug', 'accueil')->value('blocks');

        $this->artisan('emsi:campus-dakar')->assertSuccessful();

        $dakar = Page::where('slug', 'emsi/dakar')->first();
        $this->assertSame($liveDakar, $dakar->blocks);
        $types = collect($dakar->draft_blocks)->pluck('type')->all();
        $this->assertSame(['hero', 'venue', 'cards', 'campus_programs', 'equipment', 'rooms', 'artworks', 'partners', 'cta'], $types);
        $this->assertStringStartsWith('Au cœur du Grand Théâtre National', $dakar->draft_blocks[0]['data']['subtitle']);
        $this->assertSame($liveDakar[2], $dakar->draft_blocks[1], 'le bloc « lieu » saisi par l\'équipe est repris tel quel');

        $home = Page::where('slug', 'accueil')->first();
        $this->assertSame($liveHome, $home->blocks);
        $this->assertSame(['hero', 'domains', 'campus_spotlight', 'news'], collect($home->draft_blocks)->pluck('type')->all());
        $this->assertSame($this->dakar->id, $home->draft_blocks[2]['data']['campus_id']);
        $this->assertSame('154 m²', $home->draft_blocks[2]['data']['facts'][0]['value']);

        $this->assertSame('STL', Place::where('city', 'Saint-Louis')->value('code'));
    }

    public function test_a_draft_in_progress_is_kept_unless_forced(): void
    {
        Page::where('slug', 'emsi/dakar')->first()->update(['draft_blocks' => [['type' => 'text', 'data' => ['body' => 'Brouillon de Momar']]]]);

        $this->artisan('emsi:campus-dakar')->assertSuccessful();
        $this->assertSame('text', Page::where('slug', 'emsi/dakar')->first()->draft_blocks[0]['type']);

        $this->artisan('emsi:campus-dakar', ['--force' => true])->assertSuccessful();
        $this->assertSame('hero', Page::where('slug', 'emsi/dakar')->first()->draft_blocks[0]['type']);
    }

    public function test_the_home_spotlight_is_not_added_twice(): void
    {
        $home = Page::where('slug', 'accueil')->first();
        $home->update(['draft_blocks' => [...$home->blocks, ['type' => 'campus_spotlight', 'data' => ['campus_id' => $this->dakar->id]]]]);
        $home->publish();

        $this->artisan('emsi:campus-dakar')->assertSuccessful();

        $this->assertSame(1, collect(Page::where('slug', 'accueil')->first()->draft_blocks)->where('type', 'campus_spotlight')->count());
    }
}
