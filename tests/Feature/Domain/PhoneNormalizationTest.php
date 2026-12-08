<?php

namespace Tests\Feature\Domain;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Place;
use App\Models\Student;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PhoneNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_numbers_are_stored_in_a_single_format(): void
    {
        $application = Application::factory()->create(['phone' => '77 123 45 67', 'whatsapp' => '00221771234567']);

        $this->assertSame('+221 77 123 45 67', $application->fresh()->phone);
        $this->assertSame('+221 77 123 45 67', $application->fresh()->whatsapp);
    }

    public function test_the_migration_normalizes_existing_numbers(): void
    {
        $student = Student::factory()->create();
        DB::table('students')->where('id', $student->id)->update(['phone' => '771234567']);

        $migration = require database_path('migrations/2026_12_08_120000_normalize_phone_numbers.php');
        $migration->up();

        $this->assertSame('+221 77 123 45 67', $student->fresh()->phone);
    }

    public function test_a_known_student_without_email_is_found_whatever_the_phone_format_and_moves_campus(): void
    {
        $dakar = Place::create(['name' => 'EMSI Dakar', 'kind' => 'campus', 'city' => 'Dakar']);
        $saintLouis = Place::create(['name' => 'EMSI Saint-Louis', 'kind' => 'campus', 'city' => 'Saint-Louis']);
        $student = Student::factory()->create([
            'email' => null, 'phone' => '+221 77 123 45 67', 'last_name' => 'Diallo',
            'birth_date' => '2004-05-06', 'place_id' => $dakar->id,
        ]);
        $application = Application::factory()->create([
            'email' => null, 'phone' => '77.123.45.67', 'last_name' => 'DIALLO',
            'birth_date' => '2004-05-06', 'place_id' => $saintLouis->id, 'status' => ApplicationStatus::ACCEPTED,
        ]);

        app(ApplicationWorkflow::class)->enroll($application, User::factory()->create(['role' => 'directeur']));

        $this->assertSame(1, Student::count());
        $this->assertSame($saintLouis->id, $student->fresh()->place_id);
    }
}
