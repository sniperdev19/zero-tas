<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Utilisateur;

final class AuthWeb
{
    public function traiter(Request $requete, \Closure $suite, string $argument): Response
    {
        $id = Session::get('utilisateur_id');
        $utilisateur = $id ? Utilisateur::parId((int) $id) : null;

        // Relu a chaque requete : une suspension prend effet immediatement.
        if ($utilisateur === null || $utilisateur['statut'] !== 'actif' || !$utilisateur['acces_web']) {
            Session::oublier('utilisateur_id');

            return Response::redirection('/connexion');
        }
        $requete->utilisateur = $utilisateur;

        // Mot de passe provisoire : rien d'autre tant qu'il n'est pas change.
        if ($utilisateur['doit_changer_mot_de_passe'] && !in_array($requete->chemin, ['/mot-de-passe', '/deconnexion'], true)) {
            return Response::redirection('/mot-de-passe');
        }

        return $suite($requete);
    }
}
