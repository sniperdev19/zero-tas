<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Reglage;
use App\Services\ReglageService;

final class ParametreController extends PageWeb
{
    public function index(Request $requete): Response
    {
        return $this->ecran($requete);
    }

    public function enregistrer(Request $requete): Response
    {
        return $this->agir($requete, function (ReglageService $s) use ($requete): string {
            $changes = $s->enregistrer($requete->utilisateur, $requete->post, $requete);

            return $changes === 0 ? 'Aucune valeur modifiée.' : "$changes paramètre(s) enregistré(s).";
        });
    }

    public function ajouterType(Request $requete): Response
    {
        return $this->agir($requete, function (ReglageService $s) use ($requete): string {
            $s->ajouterType($requete->utilisateur, $requete->post, $requete);

            return 'Type de déchets ajouté.';
        });
    }

    public function modifierType(Request $requete): Response
    {
        return $this->agir($requete, function (ReglageService $s) use ($requete): string {
            $s->modifierType($requete->utilisateur, (int) $requete->params['id'], $requete->post, $requete);

            return 'Type de déchets enregistré.';
        });
    }

    private function agir(Request $requete, \Closure $action): Response
    {
        try {
            $message = $action(new ReglageService());
        } catch (HttpException $e) {
            if (!in_array($e->statut, [409, 422], true)) {
                throw $e;
            }

            return $this->ecran($requete, $e->champs !== [] ? implode(' ', $e->champs) : $e->getMessage(), $e->statut);
        }

        return $this->revenir('/parametres', $message);
    }

    private function ecran(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $valeurs = Reglage::tous();

        return $this->page($requete, 'parametres/index', [
            'titre' => 'Paramètres',
            'sousTitre' => "Réservé à l'administrateur",
            'menu' => 'parametres',
            'valeurs' => $valeurs,
            'bonus' => json_decode($valeurs['priorite_bonus_taille'] ?? '{}', true) ?: [],
            'types' => Reglage::types(),
            'erreur' => $erreur,
        ], $statut);
    }
}
