<?php

namespace App\Filament\Resources\MediaAssets;

use App\Filament\Resources\MediaAssets\Pages\EditMediaAsset;
use App\Filament\Resources\MediaAssets\Pages\ListMediaAssets;
use App\Filament\Support\FrenchLabels;
use App\Models\MediaAsset;
use App\Services\MediaLibrary;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;

/** Médiathèque centrale : tous les fichiers du site, leur description, leur crédit et les pages qui les utilisent. */
class MediaAssetResource extends Resource
{
    use FrenchLabels;

    protected static ?string $model = MediaAsset::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|\UnitEnum|null $navigationGroup = 'Site';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Médiathèque';

    protected static ?string $modelLabel = 'fichier';

    protected static ?string $pluralModelLabel = 'médiathèque';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(2)->schema([
                ImageEntry::make('path')->hiddenLabel()->disk('public')->imageHeight(320)
                    ->visible(fn (?MediaAsset $record) => $record?->kind === 'image'),
                TextEntry::make('file')->hiddenLabel()
                    ->visible(fn (?MediaAsset $record) => $record && $record->kind !== 'image')
                    ->state(fn (MediaAsset $record) => new HtmlString('<a class="underline" target="_blank" rel="noopener" href="'.e($record->url()).'">Ouvrir le fichier</a>')),
                TextInput::make('title')->label('Nom dans la médiathèque')->required()->maxLength(120)
                    ->helperText('Pour le retrouver ici ; ce nom n\'apparaît pas sur le site.'),
                TextInput::make('alt')->label('Description de l\'image (accessibilité)')->maxLength(200)
                    ->visible(fn (?MediaAsset $record) => $record?->kind === 'image')
                    ->helperText('Ce que montre l\'image, pour les personnes malvoyantes. Utilisée partout où l\'image n\'a pas sa propre description.'),
                TextInput::make('credit')->label('Crédit')->maxLength(200)->placeholder('Photo : Awa Ndiaye')
                    ->helperText('Photographe ou source, affiché discrètement sous l\'image sur le site.'),
            ]),
            Section::make('Informations')->columnSpan(1)->schema([
                TextEntry::make('kind')->label('Type')->formatStateUsing(fn (string $state) => MediaAsset::KINDS[$state] ?? $state),
                TextEntry::make('size')->label('Poids')->formatStateUsing(fn (int $state) => Number::fileSize($state, 1)),
                TextEntry::make('dimensions')->label('Dimensions')->visible(fn (?MediaAsset $record) => $record?->width)
                    ->state(fn (MediaAsset $record) => "{$record->width} × {$record->height} pixels"),
                TextEntry::make('usages')->label('Utilisé dans')
                    ->state(fn (MediaAsset $record) => app(MediaLibrary::class)->usages($record->path) ?: ['Nulle part pour l\'instant'])
                    ->listWithLineBreaks()->bulleted(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('path')->label('')->disk('public')->imageHeight(56)
                    ->state(fn (MediaAsset $record) => $record->kind === 'image' ? $record->path : null),
                TextColumn::make('title')->label('Nom')->weight('bold')->searchable(['title', 'alt', 'credit', 'path'])
                    ->description(fn (MediaAsset $record) => $record->credit),
                TextColumn::make('kind')->label('Type')->badge()->formatStateUsing(fn (string $state) => MediaAsset::KINDS[$state] ?? $state),
                TextColumn::make('size')->label('Poids')->formatStateUsing(fn (int $state) => Number::fileSize($state, 1))->sortable(),
                IconColumn::make('has_alt')->label('Description')->boolean()
                    ->state(fn (MediaAsset $record) => $record->kind === 'image' ? filled($record->alt) : null),
                TextColumn::make('created_at')->label('Ajouté le')->date('d/m/Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Type')->options(MediaAsset::KINDS),
                TernaryFilter::make('alt')->label('Description de l\'image')
                    ->trueLabel('Avec description')->falseLabel('Sans description')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('alt')->where('alt', '!=', ''),
                        false: fn (Builder $query) => $query->where('kind', 'image')->where(fn (Builder $q) => $q->whereNull('alt')->orWhere('alt', '')),
                    ),
            ])
            ->recordActions([EditAction::make(), self::deleteAction(DeleteAction::make())]);
    }

    /** Un fichier utilisé quelque part (page, ancienne version comprise, actualité…) n'est jamais effacé. */
    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->modalDescription('Le fichier sera effacé du site. Ce n\'est possible que s\'il n\'est utilisé nulle part.')
            ->before(function (DeleteAction $action, MediaAsset $record) {
                $usages = app(MediaLibrary::class)->usages($record->path, 5);
                if ($usages !== []) {
                    Notification::make()->danger()->title('Ce fichier est encore utilisé')
                        ->body('Retirez-le d\'abord de : '.implode(' ; ', $usages).'.')->persistent()->send();
                    $action->cancel();
                }
            })
            ->after(fn (MediaAsset $record) => Storage::disk('public')->delete($record->path));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMediaAssets::route('/'),
            'edit' => EditMediaAsset::route('/{record}/edit'),
        ];
    }
}
