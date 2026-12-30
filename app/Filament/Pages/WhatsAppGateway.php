<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Services\Waha;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Throwable;

/** Relier le numéro WhatsApp de l'école à la passerelle WAHA (QR code), vérifier qu'il l'est, envoyer un essai. */
class WhatsAppGateway extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'WhatsApp';

    protected static ?string $title = 'WhatsApp de l\'école';

    protected static ?string $slug = 'whatsapp';

    protected string $view = 'filament.pages.whatsapp-gateway';

    /** @var array{state: string, phone: ?string, qr: ?string} */
    public array $gateway = ['state' => 'not_configured', 'phone' => null, 'qr' => null];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole(UserRole::DIRECTEUR) ?? false;
    }

    public function mount(): void
    {
        $this->refreshStatus();
    }

    public function refreshStatus(): void
    {
        $this->gateway = app(Waha::class)->status();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('link')
                ->label(fn () => $this->gateway['state'] === 'stopped' ? 'Relier un numéro' : 'Redémarrer la liaison')
                ->icon(Heroicon::OutlinedQrCode)
                ->visible(fn () => in_array($this->gateway['state'], ['stopped', 'failed', 'scan'], true))
                ->action(fn () => $this->call(fn (Waha $waha) => $waha->start(), 'Liaison démarrée : scannez le QR code.')),
            Action::make('test')
                ->label('Envoyer un message d\'essai')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn () => $this->gateway['state'] === 'connected')
                ->schema([TextInput::make('phone')->label('Numéro WhatsApp')->tel()->placeholder('+221 77 123 45 67')->required()])
                ->action(function (array $data) {
                    $chatId = Waha::chatId($data['phone']);
                    if (! $chatId) {
                        Notification::make()->title('Numéro incomplet : écrivez-le avec l\'indicatif, par exemple +221 77 123 45 67.')->danger()->send();

                        return;
                    }
                    $this->call(fn (Waha $waha) => $waha->sendText($chatId, 'Message d\'essai : le WhatsApp de l\'école est bien relié.'), 'Message d\'essai envoyé.');
                }),
            Action::make('logout')
                ->label('Délier le numéro')
                ->icon(Heroicon::OutlinedLinkSlash)
                ->color('danger')
                ->visible(fn () => $this->gateway['state'] === 'connected')
                ->requiresConfirmation()
                ->modalDescription('Plus aucun message ne partira sur WhatsApp tant qu\'un numéro n\'est pas relié de nouveau. Les e-mails continuent.')
                ->action(fn () => $this->call(fn (Waha $waha) => $waha->logout(), 'Numéro délié.')),
        ];
    }

    private function call(callable $operation, string $success): void
    {
        try {
            $operation(app(Waha::class));
            Notification::make()->title($success)->success()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('WhatsApp ne répond pas. Réessayez dans un instant ; si cela continue, prévenez la personne qui s\'occupe du serveur.')->danger()->send();
        }
        $this->refreshStatus();
    }
}
