<?php

namespace Tests\Feature\Ops;

use App\Notifications\OpsAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Supervision : une panne (erreur grave, tâche échouée, file d'attente arrêtée) prévient la personne d'astreinte. */
class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['services.alerts.email' => 'astreinte@example.com', 'queue.default' => 'database']);
    }

    public function test_nothing_to_report_sends_nothing(): void
    {
        $this->artisan('emsi:health')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_a_failed_job_is_reported_once_per_hour(): void
    {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => "RuntimeException: DeepL injoignable\n#0 trace", 'failed_at' => now()]);

        $this->artisan('emsi:health')->assertSuccessful();
        $this->artisan('emsi:health')->assertSuccessful();

        Notification::assertSentOnDemandTimes(OpsAlert::class, 1);
        Notification::assertSentOnDemand(OpsAlert::class, fn (OpsAlert $alert, array $channels, object $notifiable) => $notifiable->routes['mail'] === 'astreinte@example.com'
            && str_contains($alert->subject, 'tâche') && str_contains(implode(' ', $alert->lines), 'DeepL injoignable'));
    }

    public function test_a_stalled_queue_is_reported(): void
    {
        $waiting = now()->subMinutes(30)->getTimestamp();
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $waiting, 'created_at' => $waiting]);

        $this->artisan('emsi:health')->assertSuccessful();

        Notification::assertSentOnDemand(OpsAlert::class, fn (OpsAlert $alert) => str_contains($alert->subject, 'file d\'attente'));
    }

    public function test_a_server_error_is_emailed_once_and_never_through_the_queue(): void
    {
        $sameError = fn () => new RuntimeException('Base injoignable');
        report($sameError());
        report($sameError());

        Notification::assertSentOnDemandTimes(OpsAlert::class, 1);
        $this->assertNotInstanceOf(ShouldQueue::class, new OpsAlert('Sujet', []));
    }

    public function test_without_an_alert_address_nothing_is_sent(): void
    {
        config(['services.alerts.email' => null]);
        report(new RuntimeException('Base injoignable'));

        Notification::assertNothingSent();
    }
}
