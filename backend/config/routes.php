<?php

declare(strict_types=1);

use App\Controllers\Api\ReferentielController;
use App\Controllers\Web\AuthController;
use App\Controllers\Web\DashboardController;
use App\Core\Router;

return static function (Router $router): void {
    // API mobile
    $router->get('/api/v1/referentiels', [ReferentielController::class, 'index'], ['auth.api', 'debit:api']);

    // Back-office web
    $router->get('/connexion', [AuthController::class, 'formulaire']);
    $router->post('/connexion', [AuthController::class, 'connecter'], ['debit:auth']);
    $router->get('/connexion/code', [AuthController::class, 'formulaireCode']);
    $router->post('/connexion/code', [AuthController::class, 'verifierCode'], ['debit:auth']);
    $router->post('/deconnexion', [AuthController::class, 'deconnecter'], ['auth.web']);
    $router->get('/', [DashboardController::class, 'index'], ['auth.web', 'role:superviseur,admin']);
};
