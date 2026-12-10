<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

/** Changement de son propre mot de passe (obligatoire apres un mot de passe provisoire). */
final class MotDePasseController extends PageWeb
{
    public function formulaire(Request $requete): Response
    {
        return $this->ecran($requete);
    }

    public function changer(Request $requete): Response
    {
        if ($requete->champ('nouveau') !== $requete->champ('confirmation')) {
            return $this->ecran($requete, 'Les deux saisies du nouveau mot de passe diffèrent.', 422);
        }
        try {
            (new AuthService())->remplacerMotDePasse(
                $requete->utilisateur,
                $requete->champ('actuel'),
                $requete->champ('nouveau'),
                $requete
            );
        } catch (HttpException $e) {
            if ($e->statut !== 422) {
                throw $e;
            }

            return $this->ecran($requete, implode(' ', $e->champs), 422);
        }
        Session::regenerer();
        $requete->utilisateur['doit_changer_mot_de_passe'] = 0;

        return $this->revenir('/', 'Mot de passe modifié.');
    }

    private function ecran(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        return $this->page($requete, 'auth/mot-de-passe', [
            'titre' => 'Mot de passe',
            'menu' => '',
            'erreur' => $erreur,
        ], $statut);
    }
}
