<?php

namespace App\Notifications\Channels;

use App\Services\Waha;
use Illuminate\Notifications\Notification;

/** Canal « whatsapp » des notifications : texte simple envoyé par la passerelle WAHA de l'école. */
class WhatsAppChannel
{
    public function __construct(private Waha $waha) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $chatId = Waha::chatId($notifiable->routeNotificationFor('whatsapp', $notification));
        if (! $chatId || ! $this->waha->isConfigured() || ! method_exists($notification, 'toWhatsApp')) {
            return;
        }

        // Une erreur fait échouer la tâche : elle est réessayée, puis signalée par l'alerte des tâches échouées.
        $this->waha->sendText($chatId, $notification->toWhatsApp($notifiable));
    }
}
