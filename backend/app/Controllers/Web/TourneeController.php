<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Equipe;
use App\Models\Photo;
use App\Models\Signalement;
use App\Models\Tournee;
use App\Services\TourneeService;

final class TourneeController extends PageWeb
{
    public const ONGLETS = [
        'toutes' => ['Toutes', []],
        'aujourdhui' => ['Aujourd\'hui', []],
        'planifiees' => ['Planifiées', ['planifiee']],
        'terminees' => ['Terminées', ['terminee']],
    ];

    public function liste(Request $requete): Response
    {
        $commune = $this->commune($requete);
        $onglet = is_string($requete->query['onglet'] ?? null) && isset(self::ONGLETS[$requete->query['onglet']])
            ? $requete->query['onglet']
            : 'toutes';
        $equipe = (int) $this->parametre($requete->query, 'equipe');
        $jour = gmdate('Y-m-d');

        return $this->page($requete, 'tournees/liste', [
            'titre' => 'Tournées',
            'menu' => 'tournees',
            'onglet' => $onglet,
            'equipe' => $equipe,
            'equipes' => Equipe::lister($commune),
            'chiffres' => Tournee::chiffresDuJour($commune, $jour),
            'aPlanifier' => Signalement::compterParStatut([], $commune)['valide'] ?? 0,
            'tournees' => Tournee::lister(
                $commune,
                self::ONGLETS[$onglet][1],
                $onglet === 'aujourdhui' ? $jour : null,
                $equipe
            ),
        ]);
    }

    public function nouvelle(Request $requete): Response
    {
        return $this->preparation($requete, $requete->query);
    }

    /** « Recalculer », « Enregistrer en brouillon » ou « Planifier ». */
    public function enregistrer(Request $requete): Response
    {
        $action = $requete->champ('action');
        if (!in_array($action, ['brouillon', 'planifier'], true)) {
            return $this->preparation($requete, $requete->post);
        }
        try {
            $id = (new TourneeService())->creer(
                $requete->utilisateur,
                (int) $requete->champ('equipe'),
                $requete->champ('date'),
                $this->choisis($requete->post),
                $action === 'planifier',
                $requete
            );
        } catch (HttpException $e) {
            if (!in_array($e->statut, [409, 422], true)) {
                throw $e;
            }

            return $this->preparation($requete, $requete->post, $this->message($e), $e->statut);
        }

        return $this->revenir("/tournees/$id", $action === 'planifier' ? 'Tournée planifiée.' : 'Brouillon enregistré.');
    }

    public function voir(Request $requete): Response
    {
        return $this->fiche($requete);
    }

    public function planifier(Request $requete): Response
    {
        return $this->agir($requete, 'Tournée planifiée.', static fn (TourneeService $s, int $id) =>
            $s->planifier($requete->utilisateur, $id, $requete));
    }

    public function annuler(Request $requete): Response
    {
        return $this->agir($requete, 'Tournée annulée.', static fn (TourneeService $s, int $id) =>
            $s->annuler($requete->utilisateur, $id, $requete));
    }

    private function agir(Request $requete, string $message, \Closure $action): Response
    {
        $id = (int) $requete->params['id'];
        try {
            $action(new TourneeService(), $id);
        } catch (HttpException $e) {
            if (!in_array($e->statut, [409, 422], true)) {
                throw $e;
            }

            return $this->fiche($requete, $this->message($e), $e->statut);
        }

        return $this->revenir("/tournees/$id", $message);
    }

    private function fiche(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $id = (int) $requete->params['id'];
        $t = Tournee::parId($id, $this->commune($requete)) ?? throw HttpException::introuvable();
        $etapes = Tournee::etapes($id);
        $service = new TourneeService();

        return $this->page($requete, 'tournees/detail', [
            'titre' => $t['reference'],
            'menu' => 'tournees',
            'carte' => true,
            't' => $t,
            'erreur' => $erreur,
            'etapes' => array_map(
                static fn (array $e): array => $e + ['photos' => Photo::types((int) $e['id'])],
                $etapes
            ),
            'agents' => Equipe::agents((int) $t['equipe_id']),
            'trajet' => $this->trajet(
                ['lat' => (float) $t['depart_lat'], 'lng' => (float) $t['depart_lng']] + $service->depot(),
                $etapes
            ),
        ], $statut);
    }

    /** Equipe et date, signalements a cocher, apercu de l'itineraire (maquette web/07). */
    private function preparation(Request $requete, array $saisie, ?string $erreur = null, int $statut = 200): Response
    {
        $service = new TourneeService();
        $commune = $this->commune($requete);
        $equipes = Equipe::lister($commune, true);
        $demandee = (int) $this->parametre($saisie, 'equipe');
        $equipe = array_values(array_filter($equipes, static fn (array $e): bool => (int) $e['id'] === $demandee))[0]
            ?? $equipes[0] ?? null;
        $date = $this->parametre($saisie, 'date');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            $date = gmdate('Y-m-d');
        }

        $candidats = $equipe === null ? [] : $service->candidats((int) $equipe['id']);
        // Premiere visite : les plus prioritaires, jusqu'a la capacite du vehicule.
        $coches = array_key_exists('action', $saisie) || array_key_exists('signalements', $saisie)
            ? $this->choisis($saisie)
            : array_map('intval', array_column(
                array_slice($candidats, 0, (int) ($equipe['capacite_signalements'] ?? 0)),
                'id'
            ));

        $apercu = null;
        if ($equipe !== null && $coches !== []) {
            try {
                $retenus = $service->retenus($equipe, $coches);
                $itineraire = $service->itineraire($retenus);
                $apercu = $itineraire + [
                    'etapes' => array_map(static fn (int $id): array => $retenus[$id], $itineraire['ordre']),
                ];
            } catch (HttpException $e) {
                $erreur ??= $this->message($e);
                $statut = max($statut, $e->statut);
            }
        }

        return $this->page($requete, 'tournees/nouvelle', [
            'titre' => 'Nouvelle tournée',
            'menu' => 'tournees',
            'carte' => $apercu !== null,
            'equipes' => $equipes,
            'equipe' => $equipe,
            'quartiers' => $equipe === null ? [] : Equipe::quartiers((int) $equipe['id']),
            'date' => $date,
            'candidats' => $candidats,
            'coches' => $coches,
            'depot' => $service->depot(),
            'apercu' => $apercu,
            'trajet' => $apercu === null ? null : $this->trajet($service->depot(), $apercu['etapes']),
            'erreur' => $erreur,
        ], $statut);
    }

    /** Donnees de la carte : depot puis etapes dans l'ordre. */
    private function trajet(array $depot, array $etapes): array
    {
        return [
            'depot' => ['lat' => $depot['lat'], 'lng' => $depot['lng'], 'nom' => $depot['libelle']],
            'points' => array_map(static fn (int $i, array $e): array => [
                'lat' => (float) $e['latitude'],
                'lng' => (float) $e['longitude'],
                'rang' => $i + 1,
                'etat' => $e['etape_statut'] ?? 'a_faire',
                'reference' => $e['reference'],
            ], array_keys($etapes), $etapes),
        ];
    }

    private function parametre(array $source, string $cle): string
    {
        return is_scalar($source[$cle] ?? null) ? (string) $source[$cle] : '';
    }

    /** @return list<int> identifiants coches, sans doublon */
    private function choisis(array $saisie): array
    {
        $valeurs = is_array($saisie['signalements'] ?? null) ? $saisie['signalements'] : [];

        return array_values(array_unique(array_filter(array_map(
            static fn ($v): int => is_scalar($v) ? (int) $v : 0,
            $valeurs
        ))));
    }

    private function message(HttpException $e): string
    {
        return array_values($e->champs)[0] ?? $e->getMessage();
    }
}
