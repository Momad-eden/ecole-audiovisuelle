<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\Setting;
use Illuminate\Console\Command;

/**
 * Remplace les textes « À compléter » des pages publiées par de vrais textes, tirés du dossier de projet
 * (référence de contenu) et des faits connus de l'écosystème. Tout est écrit en BROUILLON : l'équipe relit,
 * corrige puis publie dans l'admin. Seuls les textes « À compléter » sont remplacés ; le reste de la page est gardé.
 */
class CompletePagesCommand extends Command
{
    protected $signature = 'emsi:pages-a-completer {--force : Écraser un brouillon en cours}';

    protected $description = 'Écrit en brouillon les textes des pages encore marquées « À compléter » (mission, presse, campus de Saint-Louis…)';

    private const PLACEHOLDER = 'À compléter';

    public function handle(): int
    {
        $written = 0;
        foreach ($this->pages() as $slug => $build) {
            $page = Page::where('slug', $slug)->first();
            if (! $page) {
                continue;
            }
            if ($page->hasUnpublishedChanges() && ! $this->option('force')) {
                $this->warn("« {$page->title} » : un brouillon est en cours, rien n'est remplacé (--force pour l'écraser).");

                continue;
            }
            $blocks = $page->blocks ?? [];
            if (! $this->hasPlaceholder($blocks)) {
                continue;
            }

            $page->update(['draft_blocks' => $build($blocks)]);
            $this->info("« {$page->title} » : brouillon écrit.");
            $written++;
        }

        $written += $this->correctSchoolHistory();
        $this->correctSettings();

        $this->line($written
            ? 'Relisez ces brouillons dans Pages du site (« Aperçu »), corrigez si besoin, puis publiez-les. Les pages en ligne n\'ont pas changé.'
            : 'Aucune page à compléter.');

        return self::SUCCESS;
    }

    /** Impact Live Events est retiré du site (décision du 29/09/2026) : la page EMSI ne doit plus le citer. */
    private function correctSchoolHistory(): int
    {
        $page = Page::where('slug', 'emsi')->first();
        $old = 'aux côtés d\'Impact Live Studio, d\'Impact Live Events et du Centre culturel Habib Faye';
        if (! $page || $page->hasUnpublishedChanges() || ! str_contains(json_encode($page->blocks, JSON_UNESCAPED_UNICODE) ?: '', $old)) {
            return 0;
        }

        $blocks = $page->blocks;
        array_walk_recursive($blocks, function (&$value) use ($old) {
            if (is_string($value)) {
                $value = str_replace($old, 'aux côtés d\'Impact Live Studio et du Centre culturel Habib Faye', $value);
            }
        });
        $page->update(['draft_blocks' => $blocks]);
        $this->info("« {$page->title} » : brouillon écrit (Impact Live Events retiré de « Notre histoire »).");

        return 1;
    }

    /** Textes généraux restés sur « Dakar » seul ou sur l'ancien « musée » : corrigés seulement s'ils n'ont pas été retouchés. */
    private function correctSettings(): void
    {
        $setting = Setting::current();
        $fixes = [
            'description' => [
                'École de formation aux métiers techniques et artistiques du son, de la lumière, de l\'image et du spectacle vivant, à Dakar.',
                'École de formation aux métiers techniques et artistiques du son, de la lumière, de l\'image et du spectacle vivant, à Dakar et à Saint-Louis.',
            ],
            'seo_description' => [
                'Formations aux métiers techniques du son, de la lumière, de l\'image et du spectacle vivant à Dakar. Musée numérique des réalisations des apprenants.',
                'Formations aux métiers techniques du son, de la lumière, de l\'image et du spectacle vivant, à Dakar au Grand Théâtre National et à Saint-Louis.',
            ],
        ];
        foreach ($fixes as $field => [$old, $new]) {
            if ($setting->{$field} === $old) {
                $setting->update([$field => $new]);
                $this->info("Paramètres du site : « {$field} » mis à jour (Dakar et Saint-Louis).");
            }
        }
    }

    /** @return array<string, callable(array): array> */
    private function pages(): array
    {
        return [
            'mission' => fn (array $blocks) => $this->mission($blocks),
            'presse' => fn (array $blocks) => $this->press($blocks),
            'emsi/saint-louis' => fn (array $blocks) => $this->saintLouis($blocks),
            'centre-culturel' => fn (array $blocks) => $this->replaceParagraph($blocks,
                'À Saint-Louis, le Centre culturel Habib Faye accueille concerts, spectacles, résidences d\'artistes et conférences, aux côtés d\'Impact Live Studio et du campus de l\'EMSI.'),
            'centre-culturel/agenda' => fn (array $blocks) => $this->fill($blocks, [
                'subtitle' => 'Concerts, résidences d\'artistes, rencontres et projections : la programmation du Centre culturel Habib Faye, mise à jour au fil de la saison.',
            ]),
            'centre-culturel/espaces' => fn (array $blocks) => $this->fill($blocks, [
                'subtitle' => 'Salles, scène et studio à louer pour vos concerts, répétitions, enregistrements et événements. Décrivez votre projet dans le formulaire : l\'équipe vous répond avec un devis.',
            ]),
            'partenaires' => fn (array $blocks) => $this->fill($blocks, [
                'subtitle' => 'Institutions, lieux culturels et professionnels : ils mettent à disposition leurs scènes, leur matériel et leur expertise pour former la nouvelle génération de techniciens.',
            ]),
            'soutenir' => fn (array $blocks) => $this->fill($blocks, [
                'subtitle' => 'Financer une bourse, prêter du matériel, accueillir un stagiaire ou soutenir la programmation du Centre culturel : écrivez-nous, nous construirons ensemble votre soutien.',
            ]),
        ];
    }

    private function mission(array $blocks): array
    {
        $blocks = $this->fill($blocks, [
            'subtitle' => 'Former au Sénégal les techniciens du son, de la lumière et de l\'image dont la scène a besoin, et ouvrir la culture au plus grand nombre, de Saint-Louis à Dakar.',
            'body' => '<p>Les grands événements accueillis au Sénégal manquent de techniciens formés au plus haut niveau : ingénieurs du son, éclairagistes, régisseurs, cadreurs, graphistes. Il faut encore trop souvent les faire venir de l\'étranger. Dans le même temps, de jeunes techniciens de talent restent bloqués, faute de baccalauréat, à l\'entrée des études supérieures.</p>'
                .'<p>Fondés par Boubacar Tall, ingénieur du son sénégalais, l\'EMSI, Impact Live Studio et le Centre culturel Habib Faye répondent ensemble à ce double constat.</p>'
                .'<ul><li><strong>Former.</strong> Créée en 2016, l\'EMSI prépare aux métiers du son, de la lumière, de la régie de spectacle, de l\'image et de l\'infographie, sur ses campus de Dakar et de Saint-Louis.</li>'
                .'<li><strong>Ouvrir des portes.</strong> Avec le Grand Théâtre National Doudou Ndiaye Coumba Rose, l\'école ouvre un cycle de niveau BTS par la validation des acquis de l\'expérience, accessible sans le baccalauréat.</li>'
                .'<li><strong>Faire vivre la culture.</strong> Le Centre culturel Habib Faye et Impact Live Studio accueillent concerts, résidences et enregistrements, et offrent aux élèves un vrai terrain de pratique.</li></ul>',
        ]);

        return $this->withBlocks($blocks, [
            ['type' => 'stats', 'data' => ['title' => 'Nos objectifs', 'items' => [
                ['value' => '100', 'label' => 'jeunes formés et certifiés', 'detail' => 'Programme EMSI × Grand Théâtre'],
                ['value' => '30 %', 'label' => 'de filles par promotion', 'detail' => 'Objectif de chaque cohorte'],
                ['value' => '5', 'label' => 'filières techniques', 'detail' => 'Son, lumière, régie, infographie, cadrage'],
                ['value' => '2', 'label' => 'campus', 'detail' => 'Dakar et Saint-Louis'],
            ]]],
            ['type' => 'cta', 'data' => ['title' => 'Prendre part à la mission', 'text' => 'Bourses, matériel, stages, programmation : chaque soutien forme un technicien de plus.', 'buttons' => [
                ['label' => 'Nous soutenir', 'url' => '/soutenir', 'style' => 'primary'],
                ['label' => 'Nos partenaires', 'url' => '/partenaires', 'style' => 'secondary'],
            ]]],
        ]);
    }

    private function press(array $blocks): array
    {
        return $this->fill($blocks, [
            'subtitle' => 'Journalistes et médias : interviews, reportages, tournages et visuels.',
            'body' => '<p>Pour une interview, un tournage au Grand Théâtre ou à Saint-Louis, ou des photos en haute définition, écrivez-nous depuis la page <a href="/contact">Contact</a> en choisissant le sujet « Presse » : l\'équipe vous répond rapidement.</p>'
                .'<p>Le dossier de presse et les logos sont envoyés sur simple demande.</p>',
        ]);
    }

    private function saintLouis(array $blocks): array
    {
        $blocks = $this->fill($blocks, [
            'subtitle' => 'À Saint-Louis, l\'EMSI propose les mêmes formations qu\'à Dakar, avec la même exigence : son, lumière, régie de spectacle, image et infographie.',
        ]);
        foreach ($blocks as &$block) {
            if ($block['type'] === 'hero' && empty($block['data']['buttons'])) {
                $block['data']['buttons'] = [
                    ['label' => 'Candidater à Saint-Louis', 'url' => '/candidater?campus=emsi-saint-louis', 'style' => 'primary'],
                    ['label' => 'Voir les formations', 'url' => '/emsi/formations', 'style' => 'secondary'],
                ];
            }
        }
        unset($block);

        return $this->withBlocks($blocks, [
            ['type' => 'cta', 'data' => ['title' => 'Rejoignez le campus de *Saint-Louis*', 'text' => 'Candidature en ligne, réponse de l\'équipe pédagogique et entretien sur place.', 'buttons' => [
                ['label' => 'Candidater', 'url' => '/candidater?campus=emsi-saint-louis', 'style' => 'primary'],
                ['label' => 'Le campus de Dakar', 'url' => '/emsi/dakar', 'style' => 'secondary'],
            ]]],
        ]);
    }

    /** Remplace, dans tous les blocs, les champs donnés qui commencent encore par « À compléter ». */
    private function fill(array $blocks, array $texts): array
    {
        foreach ($blocks as &$block) {
            foreach ($texts as $key => $text) {
                $current = strip_tags((string) ($block['data'][$key] ?? ''));
                if (mb_stripos(trim($current), self::PLACEHOLDER) === 0) {
                    $block['data'][$key] = $text;
                }
            }
        }

        return $blocks;
    }

    /** Remplace, dans les textes riches, le paragraphe « … à compléter … » par un vrai paragraphe. */
    private function replaceParagraph(array $blocks, string $text): array
    {
        array_walk_recursive($blocks, function (&$value) use ($text) {
            if (is_string($value) && mb_stripos($value, self::PLACEHOLDER) !== false) {
                $value = preg_replace('#<p>[^<]*à compléter[^<]*</p>#iu', '<p>'.e($text, false).'</p>', $value) ?? $value;
            }
        });

        return $blocks;
    }

    /** Ajoute en fin de page les blocs d'un type encore absent. */
    private function withBlocks(array $blocks, array $extra): array
    {
        $types = array_column($blocks, 'type');
        foreach ($extra as $block) {
            if (! in_array($block['type'], $types, true)) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    private function hasPlaceholder(array $blocks): bool
    {
        return mb_stripos(json_encode($blocks, JSON_UNESCAPED_UNICODE) ?: '', self::PLACEHOLDER) !== false;
    }
}
