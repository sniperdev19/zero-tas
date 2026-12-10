<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf as Jeton;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class Csrf
{
    public function traiter(Request $requete, \Closure $suite, string $argument): Response
    {
        if (!Jeton::valide($requete->champ('_csrf'))) {
            throw HttpException::accesRefuse('Formulaire expiré. Rechargez la page et recommencez.');
        }

        return $suite($requete);
    }
}
