<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Env;
use App\Core\Response;

final class SecurityHeaders
{
    public static function appliquer(Response $reponse): Response
    {
        $reponse->entetes += [
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' https://*.tile.openstreetmap.org data:; "
                . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Cache-Control' => 'no-store',
        ];
        if (Env::production()) {
            $reponse->entetes['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        return $reponse;
    }
}
