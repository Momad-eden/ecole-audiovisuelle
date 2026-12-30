<?php

namespace App\Providers;

use App\Filament\Support\TranslationTab;
use App\Models\AgendaEvent;
use App\Models\Artwork;
use App\Models\Faq;
use App\Models\MenuItem;
use App\Models\News;
use App\Models\Page;
use App\Models\Place;
use App\Models\Program;
use App\Models\Room;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Track;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\FrontendRevalidator;
use App\Services\MediaLibrary;
use App\Services\Translation\DeepLTranslator;
use App\Services\Translation\NullTranslator;
use App\Services\Translation\Translator;
use App\Support\FrontendRequest;
use App\Support\Phone;
use App\Support\SafeUpload;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Events\RecordSaved;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FrontendRevalidator::class);
        $this->app->bind(Translator::class, fn ($app) => filled(config('services.deepl.key'))
            ? $app->make(DeepLTranslator::class)
            : new NullTranslator);
    }

    public function boot(): void
    {
        // Médiathèque : tout fichier envoyé sur le disque public depuis l'admin y est inscrit.
        FileUpload::configureUsing(fn (FileUpload $upload) => $upload->saveUploadedFileUsing(
            function (BaseFileUpload $component, TemporaryUploadedFile $file): ?string {
                $path = $component->saveUploadedFile($file);
                if ($path && $component->getDiskName() === 'public') {
                    app(MediaLibrary::class)->register($path, $file->getClientOriginalName());
                }

                return $path;
            },
        ));

        // Canal « whatsapp » des notifications : passerelle WAHA de l'école.
        Notification::extend('whatsapp', fn ($app) => $app->make(WhatsAppChannel::class));

        // Mots de passe de l'équipe : 10 caractères, lettres et chiffres ; en production, refus des mots de passe ayant fuité.
        Password::defaults(fn () => app()->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(10)->letters()->numbers());

        // Détecte en développement les chargements paresseux (N+1) et les attributs inconnus.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Types courts et stables des fiches traduites (table translations, relation polymorphe).
        Relation::morphMap([
            'page' => Page::class,
            'program' => Program::class,
            'track' => Track::class,
            'room' => Room::class,
            'artwork' => Artwork::class,
            'news' => News::class,
            'faq' => Faq::class,
            'agenda_event' => AgendaEvent::class,
            'service' => Service::class,
            'place' => Place::class,
            'menu_item' => MenuItem::class,
            'setting' => Setting::class,
        ]);

        // Onglet « Anglais » : les textes relus s'écrivent après la fiche (empreinte du français enregistré).
        Event::listen(RecordSaved::class, fn (Model $record, array $data, object $page) => TranslationTab::flush($record, $page));

        // Éditeur de texte : polices et tailles guidées (script chargé seulement avec l'éditeur).
        FilamentAsset::register([
            Js::make('rich-content-plugins/typography', resource_path('js/filament/rich-content-plugins/typography.js'))->loadedOnRequest(),
            Css::make('rich-text-typography', resource_path('css/filament/rich-text-typography.css')),
        ]);
        $this->app->extend(HtmlSanitizerConfig::class, fn (HtmlSanitizerConfig $config) => $config
            ->allowAttribute('data-font', allowedElements: 'span')
            ->allowAttribute('data-size', allowedElements: 'span'));

        // Envois de fichiers de l'admin (règle de config/livewire.php) : ni SVG, ni HTML, ni script.
        Validator::extend('safe_upload', fn (string $attribute, mixed $value) => SafeUpload::passes($value), 'Ce type de fichier est refusé : SVG, page web ou script.');

        // Formulaires publics : 5 envois par tranche de 10 minutes et par adresse IP.
        // Une salle informatique ou un cybercafé partagent une même adresse : la limite par adresse
        // reste large ; la limite par numéro de téléphone arrête les envois répétés d'une même personne.
        RateLimiter::for('bookings', fn (Request $request) => Limit::perMinutes(10, 10)->by($request->ip()));
        RateLimiter::for('applications', fn (Request $request) => [
            Limit::perMinutes(10, 20)->by('ip:'.$request->ip()),
            Limit::perMinutes(10, 5)->by('phone:'.(Phone::normalize($request->string('phone')->toString()) ?? $request->ip())),
        ]);
        RateLimiter::for('contact', fn (Request $request) => Limit::perMinutes(10, 10)->by($request->ip()));
        // Le site Next.js (même adresse pour toutes ses lectures) n'est pas limité ; les navigateurs le sont.
        RateLimiter::for('public-api', fn (Request $request) => FrontendRequest::isTrusted($request)
            ? Limit::none()
            : Limit::perMinute(120)->by($request->ip()));
    }
}
