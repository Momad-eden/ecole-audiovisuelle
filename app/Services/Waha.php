<?php

namespace App\Services;

use App\Support\Phone;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * WAHA (https://waha.devlike.pro) : passerelle WhatsApp installée sur notre serveur, reliée au numéro de l'école
 * par un QR code (comme WhatsApp Web). Ce n'est pas l'API officielle de Meta : le numéro peut être bloqué par
 * WhatsApp, d'où un numéro réservé à l'école et des messages seulement utiles (décisions aux candidats).
 *  - POST /api/sendText (en-tête X-Api-Key) : { session, chatId: « 221770001122@c.us », text }
 *  - GET /api/sessions/{session} : état ; GET /api/{session}/auth/qr?format=image : QR code à scanner
 */
class Waha
{
    public function isConfigured(): bool
    {
        return filled(config('services.waha.url')) && filled(config('services.waha.api_key'));
    }

    public function session(): string
    {
        return (string) (config('services.waha.session') ?: 'default');
    }

    /** « +221 77 123 45 67 » → « 221771234567@c.us » ; null pour un numéro sans indicatif ou inexploitable. */
    public static function chatId(?string $phone): ?string
    {
        $normalized = Phone::normalize($phone);
        if (! $normalized || ! str_starts_with($normalized, '+')) {
            return null;
        }
        $digits = (string) preg_replace('/\D+/', '', $normalized);

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? "{$digits}@c.us" : null;
    }

    public function sendText(string $chatId, string $text): void
    {
        $this->http()->post('/api/sendText', ['session' => $this->session(), 'chatId' => $chatId, 'text' => $text])->throw();
    }

    /**
     * État de la liaison pour la page « WhatsApp » de l'admin
     * (not_configured, unreachable, stopped, starting, scan, connected ou failed).
     *
     * @return array{state: string, phone: ?string, qr: ?string}
     */
    public function status(): array
    {
        $none = ['phone' => null, 'qr' => null];
        if (! $this->isConfigured()) {
            return ['state' => 'not_configured', ...$none];
        }

        try {
            $response = $this->http()->get('/api/sessions/'.rawurlencode($this->session()));
            if ($response->status() === 404) {
                return ['state' => 'stopped', ...$none];
            }
            if (! $response->successful()) {
                return ['state' => 'unreachable', ...$none];
            }

            $status = (string) $response->json('status');
            if ($status === 'WORKING') {
                $id = (string) $response->json('me.id');
                $digits = preg_match('/^(\d{6,15})/', $id, $m) ? $m[1] : null;

                return ['state' => 'connected', 'phone' => $digits ? Phone::normalize('+'.$digits) : null, 'qr' => null];
            }
            if ($status === 'SCAN_QR_CODE') {
                $qr = $this->http()->get('/api/'.rawurlencode($this->session()).'/auth/qr', ['format' => 'image']);
                $data = $qr->successful() ? $qr->json('data') : null;

                return ['state' => 'scan', 'phone' => null, 'qr' => $data ? 'data:'.($qr->json('mimetype') ?: 'image/png').';base64,'.$data : null];
            }

            return ['state' => match ($status) {
                'STARTING' => 'starting', 'STOPPED' => 'stopped', default => 'failed'
            }, ...$none];
        } catch (Throwable) {
            return ['state' => 'unreachable', ...$none];
        }
    }

    /** Crée la session (groupes et statuts ignorés) ou la redémarre ; le QR code suit. */
    public function start(): void
    {
        $path = '/api/sessions/'.rawurlencode($this->session());
        $config = ['ignore' => ['status' => true, 'groups' => true, 'channels' => true, 'broadcast' => true], 'client' => ['deviceName' => 'EMSI', 'browserName' => 'Chrome']];

        if ($this->http()->get($path)->status() === 404) {
            $this->http()->post('/api/sessions', ['name' => $this->session(), 'start' => true, 'config' => $config])->throw();

            return;
        }
        $this->http()->post("{$path}/restart")->throw();
    }

    /** Délie le numéro : plus rien ne part sur WhatsApp tant qu'un QR code n'est pas scanné de nouveau. */
    public function logout(): void
    {
        $this->http()->post('/api/sessions/'.rawurlencode($this->session()).'/logout')->throw();
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.waha.url'), '/'))
            ->withHeaders(['X-Api-Key' => (string) config('services.waha.api_key')])
            ->acceptJson()->timeout(15);
    }
}
