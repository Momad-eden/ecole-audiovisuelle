<x-filament-panels::page>
    @php($state = $gateway['state'])
    <div @if (in_array($state, ['scan', 'starting'], true)) wire:poll.5s="refreshStatus" @endif>
        <x-filament::section>
            @switch($state)
                @case('connected')
                    <p class="text-lg font-semibold text-success-600">Relié</p>
                    <p class="mt-1">Les messages aux candidats partent du numéro <strong>{{ $gateway['phone'] ?? '(inconnu)' }}</strong>.</p>
                    @break
                @case('scan')
                    <p class="text-lg font-semibold">Scannez ce QR code avec le téléphone de l'école</p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Dans WhatsApp : Réglages › Appareils connectés › Connecter un appareil. Le code change toutes les quelques secondes ; la page se met à jour toute seule.</p>
                    @if ($gateway['qr'])
                        <img src="{{ $gateway['qr'] }}" alt="QR code à scanner avec WhatsApp" class="mt-4 h-64 w-64 rounded-lg bg-white p-2">
                    @endif
                    @break
                @case('starting')
                    <p class="text-lg font-semibold">Démarrage en cours…</p>
                    <p class="mt-1">Le QR code va apparaître dans quelques secondes.</p>
                    @break
                @case('stopped')
                    <p class="text-lg font-semibold">Aucun numéro relié</p>
                    <p class="mt-1">Cliquez sur « Relier un numéro », puis scannez le QR code avec le téléphone de l'école.</p>
                    @break
                @case('not_configured')
                    <p class="text-lg font-semibold">WhatsApp n'est pas encore installé sur le serveur</p>
                    <p class="mt-1">La personne qui s'occupe du serveur doit installer la passerelle (guide de mise en ligne, partie WhatsApp). En attendant, les candidats sont prévenus par e-mail.</p>
                    @break
                @default
                    <p class="text-lg font-semibold text-danger-600">WhatsApp ne répond pas</p>
                    <p class="mt-1">Essayez « Redémarrer la liaison ». Si cela continue, prévenez la personne qui s'occupe du serveur. Les e-mails continuent de partir.</p>
            @endswitch
        </x-filament::section>

        <x-filament::section class="mt-6">
            <p class="font-semibold">Bon à savoir</p>
            <ul class="mt-2 list-disc space-y-1 ps-5 text-sm">
                <li>Utilisez un numéro réservé à l'école, jamais un numéro personnel : WhatsApp peut bloquer un numéro qui envoie beaucoup de messages automatiques.</li>
                <li>Le téléphone de l'école doit rester allumé avec WhatsApp installé ; s'il est délié, revenez ici scanner un nouveau QR code.</li>
                <li>Seuls les messages de décision partent sur WhatsApp (entretien, acceptation, liste d'attente, refus), dans le texte choisi dans Paramètres du site › Messages aux candidats.</li>
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>
