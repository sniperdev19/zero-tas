<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\AuthService;
use App\Services\StatistiqueService;

final class AuthController
{
    public function formulaire(Request $requete): Response
    {
        return Session::get('utilisateur_id') ? Response::redirection('/') : $this->ecranConnexion();
    }

    public function connecter(Request $requete): Response
    {
        $email = trim($requete->champ('email'));
        $erreurs = Validator::verifier($requete->post, [
            'email' => 'requis|email|max:150',
            'mot_de_passe' => 'requis|max:200',
        ]);
        if ($erreurs !== []) {
            return $this->ecranConnexion($email, $erreurs);
        }

        try {
            $id = (new AuthService())->verifierMotDePasse($email, $requete->champ('mot_de_passe'), $requete);
        } catch (HttpException $e) {
            return $this->ecranConnexion($email, alerte: $e->getMessage(), statut: $e->statut);
        }
        if ($id === null) {
            return $this->ecranConnexion($email, alerte: 'Identifiants incorrects.');
        }

        Session::regenerer();
        Session::oublier('utilisateur_id');
        Session::set('otp_utilisateur', $id);

        return Response::redirection('/connexion/code');
    }

    public function formulaireCode(Request $requete): Response
    {
        return Session::get('otp_utilisateur') ? $this->ecranCode() : Response::redirection('/connexion');
    }

    public function verifierCode(Request $requete): Response
    {
        $id = (int) Session::get('otp_utilisateur');
        if ($id === 0) {
            return Response::redirection('/connexion');
        }

        $erreurs = Validator::verifier($requete->post, ['code' => 'requis|chiffres:6']);
        if ($erreurs !== []) {
            return $this->ecranCode($erreurs['code']);
        }

        if (!(new AuthService())->verifierCode($id, trim($requete->champ('code')), $requete)) {
            return $this->ecranCode('Code incorrect ou expiré.');
        }

        Session::regenerer();
        Session::oublier('otp_utilisateur');
        Session::set('utilisateur_id', $id);

        return Response::redirection('/');
    }

    public function deconnecter(Request $requete): Response
    {
        Session::detruire();

        return Response::redirection('/connexion');
    }

    private function ecranConnexion(
        string $email = '',
        array $erreurs = [],
        ?string $alerte = null,
        int $statut = 0
    ): Response {
        $statut = $statut ?: ($erreurs !== [] || $alerte !== null ? 422 : 200);

        return Response::html(View::rendre('auth/connexion', [
            'titre' => 'Connexion',
            'email' => $email,
            'erreurs' => $erreurs,
            'alerte' => $alerte,
            'resume' => (new StatistiqueService())->resumeDuMois(),
        ], 'layouts/auth'), $statut);
    }

    private function ecranCode(?string $erreur = null): Response
    {
        return Response::html(View::rendre('auth/code', [
            'titre' => 'Code de vérification',
            'erreur' => $erreur,
            'resume' => (new StatistiqueService())->resumeDuMois(),
        ], 'layouts/auth'), $erreur === null ? 200 : 422);
    }
}
