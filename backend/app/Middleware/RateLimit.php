<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;

/**
 * debit:auth = 10/min/IP (routes d'authentification).
 * debit:api  = 60/min/jeton (a placer apres auth.api).
 * debit:web  = 300/min/compte (back-office : une liste charge aussi ses vignettes).
 */
final class RateLimit
{
    public function traiter(Request $requete, \Closure $suite, string $type): Response
    {
        [$cle, $max] = match ($type) {
            'auth' => ['auth|' . $requete->ip, 10],
            'web' => ['web|' . ($requete->utilisateur['id'] ?? $requete->ip), 300],
            default => ['api|' . ($requete->jetonBearer() ?? $requete->ip), 60],
        };

        if (!RateLimiter::autoriser($cle, $max)) {
            throw HttpException::tropDeRequetes();
        }

        return $suite($requete);
    }
}
