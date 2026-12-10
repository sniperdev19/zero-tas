<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** role:superviseur,admin */
final class Role
{
    public function traiter(Request $requete, \Closure $suite, string $roles): Response
    {
        if (!in_array($requete->utilisateur['role'] ?? '', explode(',', $roles), true)) {
            throw HttpException::accesRefuse();
        }

        return $suite($requete);
    }
}
