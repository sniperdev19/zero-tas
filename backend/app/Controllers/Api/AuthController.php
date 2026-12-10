<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Appareil;
use App\Models\JetonApi;
use App\Services\AuthService;
use App\Services\ProfilService;

final class AuthController
{
    public function demanderCode(Request $requete): Response
    {
        $d = $this->valider($requete, ['telephone' => 'requis|telephone']);

        return Response::succes(['expire_dans' => (new AuthService())->demanderCodeHabitant($d['telephone'], $requete)]);
    }

    public function verifier(Request $requete): Response
    {
        $d = $this->valider($requete, ['telephone' => 'requis|telephone', 'code' => 'requis|chiffres:6']);

        $session = (new AuthService())->connecterHabitant($d['telephone'], $d['code'], $requete)
            ?? throw HttpException::validation(['code' => 'Code incorrect ou expiré.']);

        return Response::succes([
            'jeton' => $session['jeton'],
            'utilisateur' => (new ProfilService())->voir($session['utilisateur_id']),
        ]);
    }

    public function connexion(Request $requete): Response
    {
        $telephone = AuthService::normaliserTelephone($requete->champ('telephone'));
        $motDePasse = $requete->champ('mot_de_passe');
        if ($telephone === '' || $motDePasse === '') {
            throw HttpException::validation(['mot_de_passe' => 'Numéro et mot de passe obligatoires.']);
        }
        $session = (new AuthService())->connecterAgent($telephone, $motDePasse, $requete)
            ?? throw HttpException::validation(['mot_de_passe' => 'Identifiants incorrects.']);

        return Response::succes([
            'jeton' => $session['jeton'],
            'utilisateur' => (new ProfilService())->voir($session['utilisateur_id']),
        ]);
    }

    public function motDePasse(Request $requete): Response
    {
        $jeton = (new AuthService())->changerMotDePasse(
            $requete->utilisateur,
            $requete->champ('actuel'),
            $requete->champ('nouveau'),
            $requete
        );

        return Response::succes(['jeton' => $jeton]);
    }

    public function deconnecter(Request $requete): Response
    {
        // Le telephone ne doit plus recevoir les notifications de ce compte.
        if ($requete->champ('jeton_push') !== '') {
            Appareil::desactiver($requete->champ('jeton_push'), (int) $requete->utilisateur['id']);
        }
        JetonApi::revoquer((string) $requete->jetonBearer());

        return Response::succes(null);
    }

    /** Telephone normalise (07 00 00 00 05 -> +2250700000005) et consentement obligatoire. */
    private function valider(Request $requete, array $regles): array
    {
        $telephone = AuthService::normaliserTelephone($requete->champ('telephone'));
        $donnees = ['telephone' => $telephone, 'code' => trim($requete->champ('code'))];

        $erreurs = Validator::verifier($donnees, $regles);
        if (!filter_var($requete->champ('consentement'), FILTER_VALIDATE_BOOL)) {
            $erreurs['consentement'] = 'Tu dois accepter les conditions pour continuer.';
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return $donnees;
    }
}
