<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthApi;
use App\Middleware\AuthWeb;
use App\Middleware\Csrf as CsrfFiltre;
use App\Middleware\RateLimit;
use App\Middleware\Role;
use App\Middleware\SecurityHeaders;

final class Kernel
{
    private const FILTRES = [
        'debit' => RateLimit::class,
        'auth.web' => AuthWeb::class,
        'auth.api' => AuthApi::class,
        'role' => Role::class,
        'csrf' => CsrfFiltre::class,
    ];

    public function __construct(private readonly Router $router)
    {
    }

    public function traiter(Request $requete): Response
    {
        View::$base = $requete->base;

        try {
            $reponse = $this->executer($requete);
        } catch (\Throwable $e) {
            $reponse = ErrorHandler::reponse($e, $requete->estApi());
        }

        if (isset($reponse->entetes['Location'])) {
            $reponse->entetes['Location'] = $requete->base . $reponse->entetes['Location'];
        }

        return SecurityHeaders::appliquer($reponse);
    }

    private function executer(Request $requete): Response
    {
        $route = $this->router->trouver($requete->methode, $requete->chemin)
            ?? throw HttpException::introuvable();
        $requete->params = $route['params'];

        $filtres = $route['filtres'];
        // Le CSRF est impose a toute ecriture web : une nouvelle route ne peut pas l'oublier.
        if (!$requete->estApi()) {
            Session::demarrer();
            if (!in_array($requete->methode, ['GET', 'HEAD', 'OPTIONS'], true)) {
                $filtres[] = 'csrf';
            }
        }

        $suite = static function (Request $r) use ($route): Response {
            [$classe, $methode] = $route['action'];

            return (new $classe())->$methode($r);
        };

        foreach (array_reverse($filtres) as $filtre) {
            [$nom, $argument] = array_pad(explode(':', $filtre, 2), 2, '');
            $classe = self::FILTRES[$nom];
            $suite = static fn (Request $r): Response => (new $classe())->traiter($r, $suite, $argument);
        }

        return $suite($requete);
    }
}
