<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les textes « À compléter » sont remplacés en brouillon ; les pages en ligne et les brouillons en cours restent intacts. */
class CompletePagesCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->artisan('emsi:site-v4', ['--home' => true])->assertSuccessful();
    }

    public function test_placeholders_are_replaced_in_drafts_only(): void
    {
        $live = Page::where('slug', 'mission')->value('blocks');

        $this->artisan('emsi:pages-a-completer')->assertSuccessful();

        foreach (['mission', 'presse', 'emsi/saint-louis', 'centre-culturel/agenda', 'centre-culturel/espaces', 'partenaires', 'soutenir'] as $slug) {
            $page = Page::where('slug', $slug)->first();
            $this->assertStringNotContainsString('À compléter', json_encode($page->draft_blocks, JSON_UNESCAPED_UNICODE), $slug);
            $this->assertStringContainsString('À compléter', json_encode($page->blocks, JSON_UNESCAPED_UNICODE), $slug);
        }

        $centre = json_encode(Page::where('slug', 'centre-culturel')->first()->draft_blocks, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsStringIgnoringCase('à compléter', $centre);
        $this->assertStringContainsString('concerts, spectacles, résidences', $centre);
        $this->assertStringNotContainsString('Impact Live Events', json_encode(Page::where('slug', 'emsi')->first()->draft_blocks, JSON_UNESCAPED_UNICODE));

        $mission = Page::where('slug', 'mission')->first();
        $this->assertSame($live, $mission->blocks);
        $this->assertSame(['hero', 'text', 'stats', 'cta'], array_column($mission->draft_blocks, 'type'));
        $this->assertSame('/candidater?campus=emsi-saint-louis', Page::where('slug', 'emsi/saint-louis')->first()->draft_blocks[0]['data']['buttons'][0]['url']);
    }

    public function test_a_draft_in_progress_is_kept_unless_forced(): void
    {
        $page = Page::where('slug', 'presse')->first();
        $page->update(['draft_blocks' => [['type' => 'text', 'data' => ['title' => 'Presse', 'body' => '<p>Texte de l\'équipe</p>']]]]);

        $this->artisan('emsi:pages-a-completer')->assertSuccessful();
        $this->assertSame('<p>Texte de l\'équipe</p>', $page->fresh()->draft_blocks[0]['data']['body']);

        $this->artisan('emsi:pages-a-completer', ['--force' => true])->assertSuccessful();
        $this->assertStringStartsWith('Journalistes et médias', $page->fresh()->draft_blocks[0]['data']['subtitle']);
    }

    public function test_outdated_mentions_are_corrected_only_when_untouched(): void
    {
        $emsi = Page::where('slug', 'emsi')->first();
        $emsi->update(['draft_blocks' => [['type' => 'text', 'data' => ['title' => 'Notre histoire', 'body' => '<p>L\'EMSI grandit aux côtés d\'Impact Live Studio, d\'Impact Live Events et du Centre culturel Habib Faye.</p>']]]]);
        $emsi->publish();
        Setting::current()->update([
            'description' => 'École de formation aux métiers techniques et artistiques du son, de la lumière, de l\'image et du spectacle vivant, à Dakar.',
            'seo_description' => 'Texte écrit par l\'équipe.',
        ]);

        $this->artisan('emsi:pages-a-completer')->assertSuccessful();

        $this->assertSame('<p>L\'EMSI grandit aux côtés d\'Impact Live Studio et du Centre culturel Habib Faye.</p>', $emsi->fresh()->draft_blocks[0]['data']['body']);
        $this->assertStringContainsString('Impact Live Events', json_encode($emsi->fresh()->blocks, JSON_UNESCAPED_UNICODE));
        $this->assertStringEndsWith('à Dakar et à Saint-Louis.', Setting::current()->description);
        $this->assertSame('Texte écrit par l\'équipe.', Setting::current()->seo_description);
    }
}
