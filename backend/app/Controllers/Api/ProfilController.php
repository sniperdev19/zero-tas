<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\ProfilService;

final class ProfilController
{
    public function voir(Request $requete): Response
    {
        return Response::succes((new ProfilService())->voir((int) $requete->utilisateur['id']));
    }

    public function modifier(Request $requete): Response
    {
        $erreurs = Validator::verifier($requete->post, [
            'nom' => 'max:80',
            'prenoms' => 'max:120',
            'quartier_id' => 'entier',
        ]);
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        // Seuls les champs envoyes et non vides sont modifies.
        $champs = [];
        foreach (['nom', 'prenoms', 'quartier_id'] as $nom) {
            $valeur = mb_scrub(trim($requete->champ($nom)));
            if ($valeur !== '') {
                $champs[$nom] = $valeur;
            }
        }

        return Response::succes((new ProfilService())->modifier((int) $requete->utilisateur['id'], $champs, $requete));
    }
}
