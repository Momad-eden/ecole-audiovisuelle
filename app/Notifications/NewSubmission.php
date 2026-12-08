<?php

namespace App\Notifications;

use App\Models\Application;
use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Alerte à l'équipe : nouvelle candidature, nouveau message de contact ou proposition de soutien. */
class NewSubmission extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $lines */
    public function __construct(public string $subject, public array $lines, public string $url) {}

    public static function application(Application $application): self
    {
        return new self(
            "Nouvelle candidature {$application->reference} — {$application->first_name} {$application->last_name}",
            array_values(array_filter([
                "Téléphone : {$application->phone}",
                $application->email ? "E-mail : {$application->email}" : null,
                $application->place?->name ? "Campus : {$application->place->name}" : null,
            ])),
            url('/admin/applications'),
        );
    }

    public static function message(ContactMessage $message): self
    {
        $kind = $message->subject === 'support' ? 'Proposition de soutien' : 'Nouveau message';

        return new self(
            "{$kind} — {$message->name}".($message->organization ? " ({$message->organization})" : ''),
            array_values(array_filter([
                'Objet : '.(ContactMessage::SUBJECTS[$message->subject] ?? $message->subject),
                $message->email ? "E-mail : {$message->email}" : null,
                $message->phone ? "Téléphone : {$message->phone}" : null,
                $message->message,
            ])),
            url('/admin/contact-messages'),
        );
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subject)->lines($this->lines)->action('Ouvrir dans l\'administration', $this->url);
    }
}
