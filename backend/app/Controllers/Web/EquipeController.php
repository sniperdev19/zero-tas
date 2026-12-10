<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Equipe;
use App\Services\EquipeService;

final class EquipeController extends PageWeb
{
    public function index(Request $requete): Response
    {
        return $this->ecran($requete);
    }

    public function creer(Request $requete): Response
    {
        return $this->agir($requete, 'Équipe créée.', static fn (EquipeService $s) =>
            $s->creer($requete->utilisateur, $requete->post, (int) $requete->champ('commune_id'), $requete));
    }

    public function modifier(Request $requete): Response
    {
        $quartiers = is_array($requete->post['quartiers'] ?? null)
            ? array_map('intval', array_filter($requete->post['quartiers'], 'is_scalar'))
            : [];

        return $this->agir($requete, 'Équipe enregistrée.', static fn (EquipeService $s) =>
            $s->modifier($requete->utilisateur, (int) $requete->params['id'], $requete->post, $quartiers, $requete));
    }

    public function ajouterAgent(Request $requete): Response
    {
        return $this->agir($requete, 'Agent ajouté. Il changera son mot de passe à la première connexion.', static fn (EquipeService $s) =>
            $s->ajouterAgent($requete->utilisateur, (int) $requete->params['id'], [
                'nom' => $requete->champ('nom'),
                'prenoms' => $requete->champ('prenoms'),
                'telephone' => $requete->champ('telephone'),
                'mot_de_passe' => $requete->champ('mot_de_passe'),
            ], $requete));
    }

    public function motDePasse(Request $requete): Response
    {
        return $this->agir($requete, 'Mot de passe provisoire enregistré.', static fn (EquipeService $s) =>
            $s->definirMotDePasse(
                $requete->utilisateur,
                (int) $requete->params['id'],
                $requete->champ('mot_de_passe'),
                $requete
            ));
    }

    public function statut(Request $requete): Response
    {
        return $this->agir($requete, 'Compte mis à jour.', static fn (EquipeService $s) =>
            $s->changerStatutAgent(
                $requete->utilisateur,
                (int) $requete->params['id'],
                $requete->champ('statut'),
                $requete
            ));
    }

    private function agir(Request $requete, string $message, \Closure $action): Response
    {
        try {
            $action(new EquipeService());
        } catch (HttpException $e) {
            if (!in_array($e->statut, [409, 422], true)) {
                throw $e;
            }

            return $this->ecran($requete, array_values($e->champs)[0] ?? $e->getMessage(), $e->statut);
        }

        return $this->revenir('/equipes', $message);
    }

    private function ecran(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $commune = $this->commune($requete);
        $mois = gmdate('Y-m-01 00:00:00');
        $equipes = array_map(static fn (array $e): array => $e + [
            'quartiers' => Equipe::quartiers((int) $e['id']),
            'choix' => Equipe::quartiersDeLaCommune((int) $e['commune_id']),
            'agents' => Equipe::agents((int) $e['id']),
            'bilan' => Equipe::bilan((int) $e['id'], $mois),
        ], Equipe::lister($commune));

        return $this->page($requete, 'equipes/index', [
            'titre' => 'Équipes',
            'menu' => 'equipes',
            'equipes' => $equipes,
            'communes' => $commune === null ? Equipe::communes() : [],
            'erreur' => $erreur,
        ], $statut);
    }
}
