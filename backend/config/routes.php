<?php

declare(strict_types=1);

use App\Controllers\Api\AuthController as AuthApiController;
use App\Controllers\Api\NotificationController;
use App\Controllers\Api\ProfilController;
use App\Controllers\Api\ReferentielController;
use App\Controllers\Api\SignalementController;
use App\Controllers\Web\AuthController;
use App\Controllers\Web\DashboardController;
use App\Core\Router;

return static function (Router $router): void {
    // API mobile
    $router->get('/api/v1/referentiels', [ReferentielController::class, 'index'], ['auth.api', 'debit:api']);

    // Connexion mobile
    $router->post('/api/v1/auth/code', [AuthApiController::class, 'demanderCode'], ['debit:auth']);
    $router->post('/api/v1/auth/verifier', [AuthApiController::class, 'verifier'], ['debit:auth']);
    $router->post('/api/v1/auth/deconnexion', [AuthApiController::class, 'deconnecter'], ['auth.api', 'debit:api']);

    // Profil et notifications
    $connecte = ['auth.api', 'debit:api'];
    $router->get('/api/v1/moi', [ProfilController::class, 'voir'], $connecte);
    $router->patch('/api/v1/moi', [ProfilController::class, 'modifier'], $connecte);
    $router->get('/api/v1/notifications', [NotificationController::class, 'index'], $connecte);
    $router->post('/api/v1/notifications/lu', [NotificationController::class, 'toutLire'], $connecte);
    $router->post('/api/v1/notifications/{id}/lu', [NotificationController::class, 'lire'], $connecte);

    // Signalements (habitant)
    $habitant = ['auth.api', 'role:habitant', 'debit:api'];
    $router->post('/api/v1/signalements/verifier-doublon', [SignalementController::class, 'verifierDoublon'], $habitant);
    $router->post('/api/v1/signalements', [SignalementController::class, 'creer'], $habitant);
    $router->get('/api/v1/signalements/miens', [SignalementController::class, 'miens'], $habitant);
    $router->get('/api/v1/signalements/proches', [SignalementController::class, 'proches'], $habitant);
    $router->get('/api/v1/signalements/{id}', [SignalementController::class, 'voir'], $habitant);
    $router->get('/api/v1/signalements/{id}/photo', [SignalementController::class, 'photo'], $habitant);
    $router->post('/api/v1/signalements/{id}/confirmer', [SignalementController::class, 'confirmer'], $habitant);

    // Back-office web
    $router->get('/connexion', [AuthController::class, 'formulaire']);
    $router->post('/connexion', [AuthController::class, 'connecter'], ['debit:auth']);
    $router->get('/connexion/code', [AuthController::class, 'formulaireCode']);
    $router->post('/connexion/code', [AuthController::class, 'verifierCode'], ['debit:auth']);
    $router->post('/deconnexion', [AuthController::class, 'deconnecter'], ['auth.web']);
    $router->get('/', [DashboardController::class, 'index'], ['auth.web', 'role:superviseur,admin']);
};
