<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte technique à la personne d'astreinte (ALERT_EMAIL).
 * Envoyée tout de suite, jamais par la file d'attente : c'est peut-être elle qui est en panne.
 */
class OpsAlert extends Notification
{
    /** @param  list<string>  $lines */
    public function __construct(public string $subject, public array $lines) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('[EMSI] '.$this->subject)->lines($this->lines);
    }
}
