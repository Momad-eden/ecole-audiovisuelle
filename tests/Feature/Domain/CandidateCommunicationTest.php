<?php

namespace Tests\Feature\Domain;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Filament\Pages\SiteSettings;
use App\Models\Application;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ApplicationDecision;
use App\Services\ApplicationWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Le candidat apprend chaque décision ; ses pièces ne sont pas gardées au-delà de la durée de conservation. */
class CandidateCommunicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_decision_emails_the_candidate_with_the_school_text(): void
    {
        Notification::fake();
        Setting::current()->update(['candidate_mails' => ['accepted' => 'Bravo {prenom}, dossier {reference} accepté.']]);
        $director = User::factory()->create(['role' => UserRole::DIRECTEUR->value]);
        $application = Application::factory()->create(['email' => 'awa@example.com', 'first_name' => 'Awa']);

        app(ApplicationWorkflow::class)->transition($application, ApplicationStatus::UNDER_REVIEW, $director);
        Notification::assertNothingSent();

        app(ApplicationWorkflow::class)->transition($application, ApplicationStatus::ACCEPTED, $director);
        Notification::assertSentOnDemand(ApplicationDecision::class, function (ApplicationDecision $mail, array $channels, object $notifiable) use ($application) {
            $text = implode(' ', $mail->toMail($notifiable)->introLines);

            return $notifiable->routes['mail'] === 'awa@example.com' && str_contains($text, "Bravo Awa, dossier {$application->reference} accepté.");
        });
    }

    public function test_interview_invitation_gives_date_and_place_and_english_candidates_get_english(): void
    {
        $application = Application::factory()->create(['locale' => 'en', 'interview_at' => '2027-01-12 10:00:00', 'interview_location' => 'Grand Théâtre, salle 2']);

        $mail = (new ApplicationDecision($application, ApplicationStatus::INTERVIEW_SCHEDULED))->toMail($application);

        $this->assertStringContainsString('interview invitation', $mail->subject);
        $this->assertStringContainsString('12/01/2027 at 10:00, Grand Théâtre, salle 2', implode(' ', $mail->introLines));
    }

    public function test_without_email_nothing_is_sent(): void
    {
        Notification::fake();
        $application = Application::factory()->create(['email' => null]);

        app(ApplicationWorkflow::class)->transition($application, ApplicationStatus::REJECTED, User::factory()->create(['role' => UserRole::GESTIONNAIRE->value]));

        Notification::assertNothingSent();
    }

    public function test_documents_of_closed_applications_are_erased_after_the_retention_period(): void
    {
        Storage::fake('local');
        $old = Application::factory()->status(ApplicationStatus::REJECTED)->create();
        $recent = Application::factory()->status(ApplicationStatus::REJECTED)->create();
        $enrolled = Application::factory()->status(ApplicationStatus::ENROLLED)->create();
        foreach ([$old, $recent, $enrolled] as $application) {
            $path = "applications/{$application->uuid}/cni.pdf";
            Storage::disk('local')->put($path, 'pdf');
            $application->forceFill(['documents' => [['type' => 'id_card', 'name' => 'cni.pdf', 'path' => $path, 'status' => 'pending']]])->saveQuietly();
        }
        Application::whereKey([$old->id, $enrolled->id])->update(['updated_at' => now()->subMonths(13)]);

        $this->artisan('emsi:purge-candidatures --dry-run')->expectsOutputToContain('1 candidature')->assertSuccessful();
        Storage::disk('local')->assertExists("applications/{$old->uuid}/cni.pdf");

        $this->artisan('emsi:purge-candidatures')->assertSuccessful();
        $this->artisan('emsi:purge-candidatures')->assertSuccessful();

        Storage::disk('local')->assertMissing("applications/{$old->uuid}/cni.pdf");
        $this->assertSame([], $old->fresh()->documents);
        $this->assertSame(1, $old->events()->where('comment', 'like', 'Pièces justificatives effacées%')->count());
        Storage::disk('local')->assertExists("applications/{$recent->uuid}/cni.pdf");
        Storage::disk('local')->assertExists("applications/{$enrolled->uuid}/cni.pdf");
    }

    public function test_the_director_edits_candidate_mails_and_retention_in_site_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'directeur']));

        Livewire::test(SiteSettings::class)
            ->assertSee('Messages aux candidats')
            ->assertSee('Protection des données')
            ->fillForm(['candidate_mails.accepted' => 'Bienvenue {prenom} !', 'retention_months' => 6])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = Setting::current()->fresh();
        $this->assertSame('Bienvenue {prenom} !', $settings->candidate_mails['accepted']);
        $this->assertSame(6, $settings->retention_months);

        $this->actingAs(User::factory()->create(['role' => 'communication']));
        Livewire::test(SiteSettings::class)->assertSee('Messages aux candidats')->assertDontSee('Protection des données');
    }

    public function test_settings_migration_rolls_back_cleanly(): void
    {
        $path = 'database/migrations/2026_12_08_110000_add_candidate_mails_and_retention_to_settings.php';
        $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('settings', 'candidate_mails'));
        $this->assertFalse(Schema::hasColumn('settings', 'retention_months'));

        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('settings', 'retention_months'));
    }
}
