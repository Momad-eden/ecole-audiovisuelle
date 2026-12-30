<?php

namespace App\Filament\Support;

use App\Models\MediaAsset;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** « Choisir dans la médiathèque » : réutiliser une image déjà envoyée au lieu de l'envoyer de nouveau. */
final class MediaPicker
{
    /** @param  string|null  $altField  champ voisin de description, rempli avec celle de la médiathèque s'il est vide */
    public static function attach(FileUpload $upload, ?string $altField = null): FileUpload
    {
        return $upload->hintAction(
            Action::make('pickFromLibrary')
                ->label('Choisir dans la médiathèque')
                ->icon(Heroicon::OutlinedPhoto)
                ->modalHeading('Choisir dans la médiathèque')
                ->modalSubmitActionLabel('Utiliser cette image')
                ->modalWidth('lg')
                ->schema([
                    Select::make('asset')->label('Image')->required()->searchable()->allowHtml()
                        ->helperText('Les plus récentes d\'abord ; tapez un nom, une description ou un crédit pour chercher.')
                        ->options(fn () => self::options(MediaAsset::query()))
                        ->getSearchResultsUsing(fn (string $search) => self::options(MediaAsset::query()->where(fn (Builder $q) => $q
                            ->where('title', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%")->orWhere('credit', 'like', "%{$search}%"))))
                        ->getOptionLabelUsing(fn ($value) => ($asset = MediaAsset::find($value)) ? self::label($asset) : null),
                ])
                ->action(function (array $data, FileUpload $component, Get $get, Set $set) use ($altField) {
                    $asset = MediaAsset::query()->where('kind', 'image')->find($data['asset']);
                    if (! $asset) {
                        return;
                    }
                    $current = $component->isMultiple() ? array_filter((array) $component->getRawState()) : [];
                    $component->state([...$current, (string) Str::uuid() => $asset->path]);
                    if ($altField && blank($get($altField)) && filled($asset->alt)) {
                        $set($altField, $asset->alt);
                    }
                }),
        );
    }

    /** @return array<int, string> */
    private static function options(Builder $query): array
    {
        return $query->where('kind', 'image')->latest()->limit(30)->get()
            ->mapWithKeys(fn (MediaAsset $asset) => [$asset->id => self::label($asset)])->all();
    }

    private static function label(MediaAsset $asset): string
    {
        return '<span class="flex items-center gap-3"><img src="'.e($asset->url()).'" alt="" class="h-10 w-14 shrink-0 rounded object-cover">'
            .'<span>'.e($asset->label()).($asset->credit ? ' <span class="text-gray-500">· '.e($asset->credit).'</span>' : '').'</span></span>';
    }
}
