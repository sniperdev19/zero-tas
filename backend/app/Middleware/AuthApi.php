<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\JetonApi;

final class AuthApi
{
    public function traiter(Request $requete, \Closure $suite, string $argument): Response
    {
        $jeton = $requete->jetonBearer();
        $utilisateur = $jeton !== null ? JetonApi::utilisateur($jeton) : null;

        if ($utilisateur === null) {
            throw HttpException::nonAuthentifie();
        }
        $requete->utilisateur = $utilisateur;

        return $suite($requete);
    }
}
