<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Les photos d'étudiants quittent le disque public pour le disque privé ; le retour arrière les remet en place. */
class StudentPhotosStorageTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_30_130000_move_student_photos_to_private_storage.php';

    public function test_student_photos_move_to_private_storage_and_back(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->artisan('migrate:rollback', ['--path' => self::MIGRATION])->assertSuccessful();

        Storage::disk('public')->put('students/photo.jpg', 'photo');
        Storage::disk('public')->put('pages/scene.jpg', 'scene');

        $this->artisan('migrate', ['--path' => self::MIGRATION])->assertSuccessful();
        Storage::disk('public')->assertMissing('students/photo.jpg');
        Storage::disk('public')->assertExists('pages/scene.jpg');
        $this->assertSame('photo', Storage::disk('local')->get('students/photo.jpg'));

        $this->artisan('migrate:rollback', ['--path' => self::MIGRATION])->assertSuccessful();
        Storage::disk('local')->assertMissing('students/photo.jpg');
        $this->assertSame('photo', Storage::disk('public')->get('students/photo.jpg'));
    }
}
