<?php

namespace App\Filament\Resources\MediaAssets\Pages;

use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Models\MediaAsset;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListMediaAssets extends ListRecords
{
    protected static string $resource = MediaAssetResource::class;

    protected ?string $subheading = 'Toutes les images, vidéos, sons et documents du site. Une image ajoutée ici se choisit ensuite dans n\'importe quelle page avec « Choisir dans la médiathèque ».';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Ajouter des fichiers')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn () => auth()->user()?->can('create', MediaAsset::class))
                ->schema([
                    FileUpload::make('files')->label('Fichiers')->multiple()->maxFiles(20)->required()
                        ->disk('public')->directory('media')->visibility('public')->maxSize(20480)->rule('safe_upload')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/webm', 'audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/mp4', 'application/pdf'])
                        ->helperText('Images JPG, PNG ou WebP, vidéos MP4, sons MP3 ou WAV, documents PDF : 20 Mo maximum par fichier.'),
                    TextInput::make('credit')->label('Crédit commun (facultatif)')->maxLength(200)->placeholder('Photo : Awa Ndiaye'),
                ])
                ->action(function (array $data) {
                    $paths = array_values((array) $data['files']);
                    if (filled($data['credit'] ?? null)) {
                        MediaAsset::whereIn('path', $paths)->whereNull('credit')->get()->each->update(['credit' => $data['credit']]);
                    }
                    Notification::make()->success()->title(count($paths).' fichier(s) ajouté(s) à la médiathèque.')
                        ->body('Pensez à décrire chaque image (accessibilité).')->send();
                }),
        ];
    }
}
