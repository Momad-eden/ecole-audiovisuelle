<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\Place;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Met en avant le campus de Dakar, au Grand Théâtre National, en BROUILLON seulement :
 *  - page « Campus de Dakar » complète (accroche, lieu, atouts, formations, matériel, univers, réalisations, appel à candidater) ;
 *  - bloc « Campus à la une » ajouté sur l'accueil, juste après « Nos trois lieux ».
 * Les blocs déjà saisis par l'équipe (lieu, formations, partenaires, matériel, univers…) sont repris tels quels ;
 * la version en ligne ne change pas : l'équipe relit l'aperçu puis publie depuis l'admin.
 * Un brouillon en cours (différent de la version en ligne) n'est remplacé qu'avec --force.
 * Corrige aussi un campus sans code de caisse (Dakar → DKR, Saint-Louis → STL), pour que chaque caisse ait sa numérotation.
 */
class CampusDakarCommand extends Command
{
    protected $signature = 'emsi:campus-dakar {--force : Remplacer un brouillon en cours}';

    protected $description = 'Prépare en brouillon la mise en avant du campus de Dakar (page du campus et accueil)';

    private const CODES = ['dakar' => 'DKR', 'saint-louis' => 'STL'];

    public function handle(): int
    {
        $this->fixCashCodes();

        $dakar = Place::campuses()->where('city', 'Dakar')->orderBy('position')->first();
        if (! $dakar) {
            $this->error('Campus de Dakar introuvable (Administration › Lieux).');

            return self::FAILURE;
        }

        $campusPage = $this->draftCampusPage($dakar);
        $home = $this->draftHome($dakar);

        if ($campusPage || $home) {
            $this->line('Relisez l\'aperçu depuis l\'admin (Pages du site), puis « Publier ».');
        }

        return self::SUCCESS;
    }

    /** Un campus sans code partagerait la numérotation de la caisse centrale. */
    private function fixCashCodes(): void
    {
        foreach (Place::campuses()->whereNull('code')->get() as $campus) {
            $code = self::CODES[Str::slug((string) $campus->city)] ?? null;
            if ($code && ! Place::where('code', $code)->exists()) {
                $campus->update(['code' => $code]);
                $this->info("Code de caisse {$code} donné au campus « {$campus->name} ».");
            }
        }
    }

    private function draftCampusPage(Place $dakar): bool
    {
        $page = Page::where('slug', 'emsi/dakar')->first();
        if (! $page) {
            $this->warn('Page « emsi/dakar » introuvable : lancez d\'abord php artisan emsi:site-v4.');

            return false;
        }
        if (! $this->mayReplace($page)) {
            return false;
        }

        $current = collect($page->blocks ?? []);
        $mine = fn (string $type) => $current->firstWhere('type', $type);
        $school = collect(Page::where('slug', 'emsi')->value('blocks') ?? []);
        $fromSchool = fn (string $type) => $school->firstWhere('type', $type);

        $hero = $mine('hero') ?? ['type' => 'hero', 'data' => ['layout' => 'compact', 'title' => 'Campus de Dakar', 'eyebrow' => 'EMSI · Campus de Dakar']];
        $subtitle = (string) ($hero['data']['subtitle'] ?? '');
        if ($subtitle === '' || str_starts_with($subtitle, 'À compléter')) {
            $hero['data']['subtitle'] = 'Au cœur du Grand Théâtre National Doudou Ndiaye Coumba Rose, apprenez les métiers du son, de l\'image et de la scène là où le spectacle se fabrique.';
        }
        $hero['data']['buttons'] = [
            ['label' => 'Candidater à Dakar', 'url' => "/candidater?campus={$dakar->slug}", 'style' => 'primary'],
            ['label' => 'Voir les formations', 'url' => '/emsi/formations', 'style' => 'secondary'],
        ];

        $equipment = $fromSchool('equipment');
        $rooms = $fromSchool('rooms');
        $artworks = $fromSchool('artworks');

        $blocks = array_values(array_filter([
            $hero,
            $mine('venue'),
            ['type' => 'cards', 'data' => [
                'title' => 'Pourquoi se former à *Dakar*',
                'items' => [
                    ['icon' => 'clapperboard', 'title' => 'Sur les plateaux du Grand Théâtre',
                        'text' => 'Vous apprenez dans les salles, sur scène et en régie d\'un grand théâtre en activité, au contact des équipes techniques.'],
                    ['icon' => 'audio-lines', 'title' => 'Le matériel des grandes scènes',
                        'text' => 'Consoles, diffusion, lumière et vidéo : vous travaillez sur le matériel professionnel de l\'école, en conditions réelles.'],
                    ['icon' => 'briefcase', 'title' => 'Un pont vers le métier',
                        'text' => 'Le programme EMSI × Grand Théâtre accueille aussi des professionnels, en perfectionnement ou en BTS par la VAE.',
                        'url' => '/emsi/professionnels'],
                ],
            ]],
            $mine('campus_programs') ?? ['type' => 'campus_programs', 'data' => ['title' => 'Les formations à Dakar', 'campus_id' => $dakar->id]],
            $equipment,
            $rooms ? ['type' => 'rooms', 'data' => [...$rooms['data'], 'eyebrow' => 'Cinq univers à Dakar']] : null,
            $artworks,
            $mine('partners'),
            ['type' => 'cta', 'data' => [
                'title' => 'Rejoignez le campus de *Dakar*',
                'text' => 'Choisissez votre formation et déposez votre dossier en ligne : nous vous répondons par e-mail à chaque étape.',
                'buttons' => [
                    ['label' => 'Candidater à Dakar', 'url' => "/candidater?campus={$dakar->slug}", 'style' => 'primary'],
                    ['label' => 'Nous contacter', 'url' => '/contact', 'style' => 'secondary'],
                ],
            ]],
        ]));

        $page->update(['draft_blocks' => $blocks]);
        $this->info('Page « Campus de Dakar » prête en brouillon ('.count($blocks).' blocs). La version en ligne n\'a pas changé.');

        return true;
    }

    private function draftHome(Place $dakar): bool
    {
        $page = Page::where('slug', 'accueil')->first();
        if (! $page || ! $this->mayReplace($page)) {
            return false;
        }

        $blocks = collect($page->blocks ?? []);
        if ($blocks->contains('type', 'campus_spotlight')) {
            $this->line('L\'accueil présente déjà un campus à la une : rien à ajouter.');

            return false;
        }

        $venue = collect(Page::where('slug', 'emsi/dakar')->value('blocks') ?? [])->firstWhere('type', 'venue');
        $spotlight = ['type' => 'campus_spotlight', 'data' => [
            'campus_id' => $dakar->id,
            'eyebrow' => 'Campus à la une',
            'title' => null,
            'text' => 'L\'EMSI forme aux métiers du son, de l\'image et de la scène dans les locaux du Grand Théâtre National, à Dakar, sur du matériel professionnel.',
            'image' => $venue['data']['image'] ?? null,
            'image_alt' => $venue['data']['image_alt'] ?? null,
            'facts' => array_slice($venue['data']['facts'] ?? [], 0, 4),
            'show_programs' => true,
        ]];

        $after = $blocks->search(fn ($block) => ($block['type'] ?? null) === 'domains');
        $position = $after === false ? min(1, $blocks->count()) : $after + 1;
        $draft = $blocks->values()->all();
        array_splice($draft, $position, 0, [$spotlight]);

        $page->update(['draft_blocks' => $draft]);
        $this->info('Accueil prêt en brouillon : « Campus à la une » (Dakar) ajouté après « Nos trois lieux ». La version en ligne n\'a pas changé.');

        return true;
    }

    private function mayReplace(Page $page): bool
    {
        if ($page->hasUnpublishedChanges() && ! $this->option('force')) {
            $this->warn("Un brouillon de « {$page->title} » est en cours (différent de la version en ligne) : rien n'est remplacé. Relancez avec --force pour l'écraser.");

            return false;
        }

        return true;
    }
}
