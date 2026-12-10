<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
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

    public function deconnecter(Request $requete): Response
    {
        JetonApi::revoquer((string) $requete->jetonBearer());

        return Response::succes(null);
    }

    /** Telephone normalise (07 00 00 00 05 -> +2250700000005) et consentement obligatoire. */
    private function valider(Request $requete, array $regles): array
    {
        $telephone = preg_replace('/[\s.\-]/', '', $requete->champ('telephone'));
        if (preg_match('/^\d{10}$/D', $telephone)) {
            $telephone = '+225' . $telephone;
        }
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
