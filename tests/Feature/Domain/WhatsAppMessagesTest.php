<?php

namespace Tests\Feature\Domain;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Filament\Pages\WhatsAppGateway;
use App\Models\Application;
use App\Models\Setting;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use App\Services\Waha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Les décisions partent aussi sur WhatsApp, par la passerelle WAHA de l'école, sans jamais bloquer la décision. */
class WhatsAppMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.waha' => ['url' => 'http://waha:3000', 'api_key' => 'cle-essai', 'session' => 'default']]);
        $this->director = User::factory()->create(['role' => UserRole::DIRECTEUR->value]);
    }

    private function accept(Application $application): Application
    {
        $workflow = app(ApplicationWorkflow::class);
        $workflow->transition($application, ApplicationStatus::UNDER_REVIEW, $this->director);
        $workflow->transition($application, ApplicationStatus::ACCEPTED, $this->director);

        return $application->refresh();
    }

    /** Requêtes envoyées à WAHA (le site Next.js est aussi prévenu à chaque changement de réglage). */
    private function wahaRequests(): array
    {
        return Http::recorded(fn (Request $request) => str_starts_with($request->url(), 'http://waha:3000/'))
            ->map(fn (array $pair) => $pair[0])->values()->all();
    }

    public function test_chat_id_comes_from_the_phone_number(): void
    {
        $this->assertSame('221771234567@c.us', Waha::chatId('+221 77 123 45 67'));
        $this->assertSame('221771234567@c.us', Waha::chatId('77 123 45 67'));
        $this->assertSame('33612345678@c.us', Waha::chatId('+33 6 12 34 56 78'));
        $this->assertNull(Waha::chatId(null));
        $this->assertNull(Waha::chatId('12'));
    }

    public function test_a_decision_is_sent_on_whatsapp_with_the_school_text(): void
    {
        Http::fake(['waha:3000/api/sendText' => Http::response(['id' => 'msg-1'])]);
        Setting::current()->update(['candidate_mails' => ['accepted' => 'Bravo {prenom}, dossier {reference} accepté.']]);
        $application = Application::factory()->create(['first_name' => 'Awa', 'email' => null, 'whatsapp' => '+221 77 000 11 22']);

        $this->accept($application);

        $this->assertCount(1, $this->wahaRequests());
        Http::assertSent(fn (Request $request) => $request->url() === 'http://waha:3000/api/sendText'
            && $request->hasHeader('X-Api-Key', 'cle-essai')
            && $request['session'] === 'default'
            && $request['chatId'] === '221770001122@c.us'
            && str_starts_with($request['text'], 'Bonjour Awa,')
            && str_contains($request['text'], "Bravo Awa, dossier {$application->reference} accepté."));
    }

    public function test_the_phone_is_used_when_no_whatsapp_number_was_given(): void
    {
        Http::fake(['*' => Http::response(['id' => 'msg-1'])]);
        $application = Application::factory()->create(['whatsapp' => null, 'phone' => '+221 78 111 22 33']);

        $this->accept($application);

        $this->assertSame('221781112233@c.us', $this->wahaRequests()[0]['chatId']);
    }

    public function test_nothing_goes_to_whatsapp_when_the_school_turned_it_off_or_the_gateway_is_missing(): void
    {
        Http::fake();
        Setting::current()->update(['whatsapp_notifications' => false]);
        $this->accept(Application::factory()->create());
        $this->assertSame([], $this->wahaRequests());

        Setting::current()->update(['whatsapp_notifications' => true]);
        config(['services.waha.url' => null]);
        $this->accept(Application::factory()->create());
        $this->assertSame([], $this->wahaRequests());
    }

    public function test_a_whatsapp_failure_never_cancels_the_decision(): void
    {
        Http::fake(['*' => Http::response('panne', 500)]);

        $application = $this->accept(Application::factory()->create(['email' => null]));

        $this->assertSame(ApplicationStatus::ACCEPTED, $application->status);
    }

    public function test_the_director_links_the_school_number_by_qr_code(): void
    {
        Http::fake([
            'waha:3000/api/sessions/default' => Http::sequence()
                ->push(['message' => 'introuvable'], 404) // page ouverte : aucun numéro relié
                ->push(['message' => 'introuvable'], 404) // « Relier un numéro » : la session n'existe pas
                ->push(['status' => 'SCAN_QR_CODE']),
            'waha:3000/api/sessions' => Http::response(['name' => 'default']),
            'waha:3000/api/default/auth/qr*' => Http::response(['mimetype' => 'image/png', 'data' => 'QUJD']),
        ]);
        $this->actingAs($this->director);

        Livewire::test(WhatsAppGateway::class)
            ->assertSee('Aucun numéro relié')
            ->callAction('link')
            ->assertSee('Scannez ce QR code')
            ->assertSeeHtml('src="data:image/png;base64,QUJD"');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'http://waha:3000/api/sessions' && $request['name'] === 'default' && $request['start'] === true);
    }

    public function test_the_page_shows_the_linked_number_and_is_kept_for_the_director(): void
    {
        Http::fake(['waha:3000/api/sessions/default' => Http::response(['status' => 'WORKING', 'me' => ['id' => '221770001122@c.us']])]);

        $this->actingAs($this->director);
        Livewire::test(WhatsAppGateway::class)->assertSee('Relié')->assertSee('+221 77 000 11 22');

        $this->actingAs(User::factory()->create(['role' => UserRole::SECRETAIRE->value]))
            ->get(WhatsAppGateway::getUrl())->assertForbidden();
    }

    public function test_without_the_gateway_the_page_explains_that_emails_still_go(): void
    {
        config(['services.waha.url' => null]);
        Http::fake();
        $this->actingAs($this->director);

        Livewire::test(WhatsAppGateway::class)->assertSee('pas encore installé sur le serveur');
        $this->assertSame([], $this->wahaRequests());
    }

    public function test_the_setting_migration_rolls_back_cleanly(): void
    {
        $path = 'database/migrations/2026_12_30_100000_add_whatsapp_notifications_to_settings.php';
        $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('settings', 'whatsapp_notifications'));

        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        $this->assertTrue(Setting::current()->refresh()->whatsapp_notifications);
    }
}
