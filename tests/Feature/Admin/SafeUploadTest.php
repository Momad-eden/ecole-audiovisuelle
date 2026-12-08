<?php

namespace Tests\Feature\Admin;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Tout envoi de fichier dans l'admin (Livewire) refuse ce qu'un navigateur exécuterait : SVG, HTML, scripts. */
class SafeUploadTest extends TestCase
{
    private function accepted(UploadedFile $file): bool
    {
        return Validator::make(['file' => $file], ['file' => config('livewire.temporary_file_upload.rules')])->passes();
    }

    public function test_svg_html_and_scripts_are_refused(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $this->assertFalse($this->accepted(UploadedFile::fake()->createWithContent('logo.svg', $svg)));
        $this->assertFalse($this->accepted(UploadedFile::fake()->createWithContent('photo.png', $svg)), 'SVG renommé en .png');
        $this->assertFalse($this->accepted(UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(1)</script></html>')));
        $this->assertFalse($this->accepted(UploadedFile::fake()->createWithContent('outil.php', '<?php echo 1;')));
    }

    public function test_photos_documents_sounds_and_videos_pass(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $this->assertTrue($this->accepted(UploadedFile::fake()->createWithContent('logo.png', $png)));
        $this->assertTrue($this->accepted(UploadedFile::fake()->create('brochure.pdf', 100, 'application/pdf')));
        $this->assertTrue($this->accepted(UploadedFile::fake()->create('morceau.mp3', 100, 'audio/mpeg')));
        $this->assertTrue($this->accepted(UploadedFile::fake()->create('film.mp4', 100, 'video/mp4')));
    }
}
