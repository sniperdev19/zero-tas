<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Photo;
use App\Models\Referentiel;
use App\Models\Signalement;
use App\Models\Utilisateur;
use App\Services\PhotoService;
use App\Services\PrioriteService;
use App\Services\SignalementService;

final class SignalementController extends PageWeb
{
    private const PAR_PAGE = 10;
    public const ONGLETS = [
        'tous' => ['Tous', []],
        'en_attente' => ['En attente', ['en_attente']],
        'valide' => ['Validés', ['valide']],
        'assigne' => ['Assignés', ['assigne']],
        'ramasse' => ['Ramassés', ['ramasse']],
        'impossible' => ['Reportés', ['impossible']],
        'ecartes' => ['Rejetés / doublons', ['rejete', 'doublon']],
    ];

    public function liste(Request $requete): Response
    {
        $f = $this->filtres($requete->query);
        $commune = $this->commune($requete);
        $comptes = Signalement::compterParStatut($f, $commune);

        $nombres = [];
        foreach (self::ONGLETS as $cle => [, $statuts]) {
            $nombres[$cle] = $statuts === []
                ? array_sum($comptes)
                : array_sum(array_intersect_key($comptes, array_flip($statuts)));
        }
        $pages = max(1, (int) ceil($nombres[$f['onglet']] / self::PAR_PAGE));
        $page = min($f['page'], $pages);

        return $this->page($requete, 'signalements/liste', [
            'titre' => 'Signalements',
            'sousTitre' => $nombres['tous'] . ' signalement(s)',
            'menu' => 'signalements',
            'filtres' => $f,
            'nombres' => $nombres,
            'page' => $page,
            'pages' => $pages,
            'signalements' => Signalement::lister(
                $f,
                self::ONGLETS[$f['onglet']][1],
                $f['tri'],
                $commune,
                self::PAR_PAGE,
                ($page - 1) * self::PAR_PAGE
            ),
            'quartiers' => Referentiel::quartiers(),
            'types' => Referentiel::typesDechets(),
        ]);
    }

    public function voir(Request $requete): Response
    {
        return $this->detail($requete);
    }

    public function valider(Request $requete): Response
    {
        return $this->decider($requete, 'Signalement validé.', static fn (SignalementService $s, int $id) =>
            $s->valider($requete->utilisateur, $id, $requete));
    }

    public function rejeter(Request $requete): Response
    {
        return $this->decider($requete, 'Signalement rejeté.', static fn (SignalementService $s, int $id) =>
            $s->rejeter($requete->utilisateur, $id, $requete->champ('motif'), $requete));
    }

    public function doublon(Request $requete): Response
    {
        return $this->decider($requete, 'Signalement marqué comme doublon.', static fn (SignalementService $s, int $id) =>
            $s->marquerDoublon($requete->utilisateur, $id, $requete->champ('reference'), $requete));
    }

    public function revalider(Request $requete): Response
    {
        return $this->decider($requete, 'Signalement remis à planifier.', static fn (SignalementService $s, int $id) =>
            $s->revalider($requete->utilisateur, $id, $requete));
    }

    public function photo(Request $requete): Response
    {
        $s = Signalement::dansPortee((int) $requete->params['id'], $this->commune($requete))
            ?? throw HttpException::introuvable();
        $type = ($requete->query['type'] ?? 'avant') === 'apres' ? 'apres' : 'avant';
        $photo = Photo::dernier((int) $s['id'], $type);
        $contenu = $photo === null ? null : (new PhotoService())->lire($photo['chemin']);

        return Response::image($contenu ?? throw HttpException::introuvable());
    }

    /** Succes : redirection ; refus : la fiche est reaffichee avec le message. */
    private function decider(Request $requete, string $message, \Closure $action): Response
    {
        $id = (int) $requete->params['id'];
        try {
            $action(new SignalementService(), $id);
        } catch (HttpException $e) {
            if (!in_array($e->statut, [409, 422], true)) {
                throw $e;
            }

            return $this->detail($requete, array_values($e->champs)[0] ?? $e->getMessage(), $e->statut);
        }

        return $this->revenir("/signalements/$id", $message);
    }

    private function detail(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $commune = $this->commune($requete);
        $id = (int) $requete->params['id'];
        $s = Signalement::dansPortee($id, $commune) ?? throw HttpException::introuvable();

        $parametres = Referentiel::parametres([
            'priorite_points_confirmation', 'priorite_plafond_confirmations', 'priorite_bonus_taille',
            'rayon_doublon_m',
        ]);
        $rayon = (float) $parametres['rayon_doublon_m'];

        return $this->page($requete, 'signalements/detail', [
            'titre' => $s['reference'],
            'menu' => 'signalements',
            'carte' => true,
            's' => $s,
            'erreur' => $erreur,
            'saisie' => ['motif' => $requete->champ('motif'), 'reference' => $requete->champ('reference')],
            'score' => (new PrioriteService())->detailler($s, $parametres),
            'auteur' => Utilisateur::parId((int) $s['habitant_id']),
            'nbAuteur' => Signalement::totauxHabitant((int) $s['habitant_id'])['total'],
            'voisins' => $this->voisins($s, $rayon, $commune),
            'rayon' => (int) $rayon,
            'journal' => Signalement::journalComplet($id),
            'origine' => $s['doublon_de_id'] === null
                ? null
                : Signalement::dansPortee((int) $s['doublon_de_id'], $commune),
        ], $statut);
    }

    /** Autres signalements au meme endroit (ouverts ou ramasses), dans la portee. */
    private function voisins(array $s, float $rayon, ?int $commune): array
    {
        $voisins = Signalement::autour(
            (float) $s['latitude'],
            (float) $s['longitude'],
            $rayon,
            [...Signalement::OUVERTS, 'ramasse']
        );

        return array_values(array_filter(
            $voisins,
            static fn (array $v): bool => (int) $v['id'] !== (int) $s['id']
                && Signalement::dansPortee((int) $v['id'], $commune) !== null
        ));
    }

    /** Filtres de l'URL, ramenes a des valeurs connues. */
    private function filtres(array $q): array
    {
        $texte = static fn (string $cle): string => is_string($q[$cle] ?? null) ? mb_scrub(trim($q[$cle])) : '';
        $date = static fn (string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) ? $v : '';

        return [
            'onglet' => array_key_exists($texte('onglet'), self::ONGLETS) ? $texte('onglet') : 'tous',
            'quartier_id' => (int) $texte('quartier_id'),
            'type_dechet_id' => (int) $texte('type_dechet_id'),
            'taille' => in_array($texte('taille'), ['petit', 'moyen', 'gros'], true) ? $texte('taille') : '',
            'du' => $date($texte('du')),
            'au' => $date($texte('au')),
            'q' => mb_substr($texte('q'), 0, 80),
            'tri' => $texte('tri') === 'date' ? 'date' : 'priorite',
            'page' => max(1, (int) $texte('page')),
        ];
    }
}
