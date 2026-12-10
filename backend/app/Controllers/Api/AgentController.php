<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Format;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Equipe;
use App\Models\Photo;
use App\Models\Tournee;
use App\Services\PhotoService;
use App\Services\TourneeService;

/** Tournee de l'agent : tout est limite a son equipe. */
final class AgentController
{
    public function tourneeDuJour(Request $requete): Response
    {
        return $this->etat($this->agent($requete));
    }

    public function demarrer(Request $requete): Response
    {
        $agent = $this->agent($requete);
        (new TourneeService())->demarrer($agent, (int) $requete->params['id'], $requete);

        return $this->etat($agent);
    }

    public function terminer(Request $requete): Response
    {
        $agent = $this->agent($requete);
        (new TourneeService())->terminer($agent, (int) $requete->params['id'], $requete);

        return $this->etat($agent);
    }

    public function fait(Request $requete): Response
    {
        $agent = $this->agent($requete);
        if ($requete->champ('_envoi_trop_gros') !== '') {
            throw HttpException::validation(['photo' => 'La photo ne doit pas dépasser 5 Mo.']);
        }
        (new TourneeService())->marquerFait(
            $agent,
            (int) $requete->params['id'],
            $requete->fichier('photo'),
            $requete->champ('remarque'),
            $requete
        );

        return $this->etat($agent);
    }

    public function impossible(Request $requete): Response
    {
        $agent = $this->agent($requete);
        (new TourneeService())->marquerImpossible(
            $agent,
            (int) $requete->params['id'],
            $requete->champ('motif'),
            $requete
        );

        return $this->etat($agent);
    }

    public function photo(Request $requete): Response
    {
        $agent = $this->agent($requete);
        $id = (int) $requete->params['id'];
        $type = ($requete->query['type'] ?? 'avant') === 'apres' ? 'apres' : 'avant';
        $photo = Tournee::signalementDeLEquipe($id, (int) $agent['equipe_id']) ? Photo::dernier($id, $type) : null;
        $contenu = $photo === null ? null : (new PhotoService())->lire($photo['chemin']);

        return Response::image($contenu ?? throw HttpException::introuvable());
    }

    /** Chiffres du mois et dernieres tournees de l'equipe (maquette agent/08). */
    public function bilan(Request $requete): Response
    {
        $equipe = (int) $this->agent($requete)['equipe_id'];

        return Response::succes(Equipe::bilan($equipe, gmdate('Y-m-01 00:00:00')) + [
            'tournees' => array_map(static fn (array $t): array => [
                'reference' => $t['reference'],
                'date' => $t['date_prevue'],
                'etapes' => (int) $t['nb_etapes'],
                'distance_km' => (float) $t['distance_km'],
            ], Tournee::dernieresTerminees($equipe)),
        ]);
    }

    private function agent(Request $requete): array
    {
        if ($requete->utilisateur['doit_changer_mot_de_passe']) {
            throw HttpException::accesRefuse('Change d\'abord ton mot de passe provisoire.');
        }

        return $requete->utilisateur;
    }

    /** Etat complet de la tournee du jour, renvoye apres chaque action : le telephone le garde hors connexion. */
    private function etat(array $agent): Response
    {
        $equipeId = (int) $agent['equipe_id'];
        $equipe = $equipeId === 0 ? null : Equipe::parId($equipeId, null);
        $t = $equipe === null ? null : Tournee::duJour($equipeId, gmdate('Y-m-d'));

        return Response::succes([
            'equipe' => $equipe === null ? null : ['nom' => $equipe['nom'], 'vehicule' => $equipe['vehicule']],
            'depot' => (new TourneeService())->depot(),
            'tournee' => $t === null ? null : [
                'id' => (int) $t['id'],
                'reference' => $t['reference'],
                'statut' => $t['statut'],
                'date' => $t['date_prevue'],
                'distance_km' => (float) $t['distance_km'],
                'demarree_le' => $this->iso($t['demarree_le']),
                'terminee_le' => $this->iso($t['terminee_le']),
                'etapes' => array_map($this->etape(...), Tournee::etapes((int) $t['id'])),
            ],
        ]);
    }

    private function etape(array $e): array
    {
        return [
            'id' => (int) $e['etape_id'],
            'ordre' => (int) $e['ordre'],
            'statut' => $e['etape_statut'],
            'motif' => $e['motif'],
            'fait_le' => $this->iso($e['fait_le']),
            'signalement' => [
                'id' => (int) $e['id'],
                'reference' => $e['reference'],
                'latitude' => (float) $e['latitude'],
                'longitude' => (float) $e['longitude'],
                'quartier' => $e['quartier'],
                'repere' => $e['repere'],
                'commentaire' => $e['commentaire'],
                'type' => $e['type_libelle'],
                'couleur_hex' => $e['couleur_hex'],
                'taille' => $e['taille'],
                'priorite' => Format::priorite((int) $e['score_priorite']),
                'nb_confirmations' => (int) $e['nb_confirmations'],
                'cree_le' => $this->iso($e['cree_le']),
            ],
        ];
    }

    private function iso(?string $date): ?string
    {
        return $date === null ? null : str_replace(' ', 'T', $date) . 'Z';
    }
}
