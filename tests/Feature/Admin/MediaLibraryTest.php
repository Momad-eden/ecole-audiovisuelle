<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Filament\Resources\MediaAssets\Pages\EditMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\ListMediaAssets;
use App\Filament\Resources\News\Pages\CreateNews;
use App\Models\MediaAsset;
use App\Models\News;
use App\Models\Page;
use App\Models\User;
use App\Services\MediaLibrary;
use App\Support\Media;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Médiathèque centrale : chaque fichier a sa fiche (description, crédit), se réutilise et n'est jamais effacé s'il sert. */
class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => UserRole::COMMUNICATION->value]));
    }

    /** Une vraie image PNG (en-tête complet), sans dépendre de l'extension GD. */
    private static function png(int $width = 800, int $height = 600): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NN', $width, $height)."\x08\x02\x00\x00\x00")
            .$chunk('IDAT', gzcompress(str_repeat("\x00".str_repeat("\x00\x00\x00", $width), $height))).$chunk('IEND', '');
    }

    private static function upload(string $name, int $width = 800, int $height = 600): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::png($width, $height));
    }

    private function image(string $path, int $width = 800, int $height = 600): MediaAsset
    {
        Storage::disk('public')->put($path, self::png($width, $height));

        return app(MediaLibrary::class)->register($path);
    }

    public function test_files_added_in_the_library_get_their_card(): void
    {
        Livewire::test(ListMediaAssets::class)
            ->callAction('upload', ['files' => [self::upload('grand-theatre_scene.png', 1200, 800)], 'credit' => 'Photo : EMSI'])
            ->assertHasNoActionErrors();

        $asset = MediaAsset::sole();
        $this->assertStringStartsWith('media/', $asset->path);
        $this->assertSame(['image', 1200, 800, 'Grand theatre scene', 'Photo : EMSI'], [$asset->kind, $asset->width, $asset->height, $asset->title, $asset->credit]);
        Storage::disk('public')->assertExists($asset->path);
    }

    public function test_an_image_sent_from_any_form_is_added_to_the_library(): void
    {
        Livewire::test(CreateNews::class)
            ->fillForm(['title' => 'Rentrée', 'slug' => 'rentree', 'content' => '<p>Bienvenue</p>', 'image' => [self::upload('rentree.png', 64, 48)]])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(News::sole()->image, MediaAsset::sole()->path);
    }

    public function test_existing_files_are_registered_once_and_test_pages_are_left_out(): void
    {
        Storage::disk('public')->put('pages/scene.jpg', self::png(10, 10));
        Storage::disk('public')->put('pages/audio/titre.mp3', 'son');
        Storage::disk('public')->put('pages/essai-heros/essai.jpg', 'x');
        Storage::disk('public')->put('livewire-tmp/tmp.jpg', 'x');
        Storage::disk('public')->put('students/photo-identite.jpg', 'x');

        $this->artisan('emsi:mediatheque')->expectsOutput('2 fichier(s) ajouté(s) à la médiathèque.')->assertSuccessful();
        $this->artisan('emsi:mediatheque')->expectsOutput('La médiathèque est à jour.')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['pages/scene.jpg', 'pages/audio/titre.mp3'], MediaAsset::pluck('path')->all());
    }

    public function test_usages_are_found_in_page_blocks_old_versions_and_records(): void
    {
        $asset = $this->image('pages/grand-theatre.jpg');
        Page::create(['title' => 'Campus de Dakar', 'slug' => 'emsi/dakar', 'type' => 'free',
            'draft_blocks' => [['type' => 'text_image', 'data' => ['title' => 'Le lieu', 'image' => 'pages/grand-theatre.jpg']]]])->publish();
        News::create(['title' => 'Rentrée', 'slug' => 'rentree', 'content' => 'x', 'image' => 'pages/grand-theatre.jpg']);

        $usages = app(MediaLibrary::class)->usages($asset->path);

        $this->assertContains('Page : Campus de Dakar', $usages);
        $this->assertContains('Actualité : Rentrée', $usages);
        $this->assertSame([], app(MediaLibrary::class)->usages('pages/grand-theatre-2.jpg'));
    }

    public function test_a_file_in_use_is_never_deleted(): void
    {
        $used = $this->image('news/rentree.jpg');
        News::create(['title' => 'Rentrée', 'slug' => 'rentree', 'content' => 'x', 'image' => 'news/rentree.jpg']);

        Livewire::test(EditMediaAsset::class, ['record' => $used->getRouteKey()])
            ->callAction(DeleteAction::class)
            ->assertNotified('Ce fichier est encore utilisé');

        $this->assertModelExists($used);
        Storage::disk('public')->assertExists('news/rentree.jpg');

        $unused = $this->image('media/inutile.jpg');
        Livewire::test(ListMediaAssets::class)->callAction(TestAction::make(DeleteAction::getDefaultName())->table($unused));

        $this->assertModelMissing($unused);
        Storage::disk('public')->assertMissing('media/inutile.jpg');
    }

    public function test_description_and_credit_of_the_library_reach_the_site(): void
    {
        $asset = $this->image('pages/scene.jpg');
        $asset->update(['alt' => 'La grande salle du Grand Théâtre', 'credit' => 'Photo : Awa Ndiaye']);

        $this->assertSame(['url' => Storage::disk('public')->url('pages/scene.jpg'), 'alt' => 'La grande salle du Grand Théâtre', 'credit' => 'Photo : Awa Ndiaye'],
            Media::image('pages/scene.jpg'));
        $this->assertSame('Scène vue du balcon', Media::image('pages/scene.jpg', 'Scène vue du balcon')['alt']);
        $this->assertSame(['url' => Storage::disk('public')->url('pages/autre.jpg'), 'alt' => '', 'credit' => null], Media::image('pages/autre.jpg'));
    }

    public function test_an_image_of_the_library_is_picked_from_a_form_with_its_description(): void
    {
        $asset = $this->image('media/scene.jpg');
        $asset->update(['alt' => 'La scène éclairée']);

        Livewire::test(CreateNews::class)
            ->callAction(TestAction::make('pickFromLibrary')->schemaComponent('image'), ['asset' => $asset->id])
            ->assertHasNoActionErrors()
            ->fillForm(['title' => 'Concert', 'slug' => 'concert', 'content' => '<p>Ce soir</p>'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('media/scene.jpg', News::sole()->image);
    }

    public function test_the_library_is_kept_for_content_roles(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SECRETAIRE->value]))
            ->get(MediaAssetResource::getUrl())->assertForbidden();
    }

    public function test_the_migration_rolls_back_cleanly(): void
    {
        $path = 'database/migrations/2026_12_30_120000_create_media_assets_table.php';
        $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('media_assets'));

        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('media_assets'));
    }
}
