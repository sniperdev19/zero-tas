<?php

declare(strict_types=1);

use App\Controllers\Api\AgentController;
use App\Controllers\Api\AuthController as AuthApiController;
use App\Controllers\Api\NotificationController;
use App\Controllers\Api\ProfilController;
use App\Controllers\Api\ReferentielController;
use App\Controllers\Api\SignalementController;
use App\Controllers\Web\AuthController;
use App\Controllers\Web\CarteController;
use App\Controllers\Web\JournalController;
use App\Controllers\Web\MotDePasseController;
use App\Controllers\Web\ParametreController;
use App\Controllers\Web\StatistiqueController;
use App\Controllers\Web\UtilisateurController;
use App\Controllers\Web\QuartierController;
use App\Controllers\Web\SignalementController as SignalementWebController;
use App\Controllers\Web\DashboardController;
use App\Controllers\Web\EquipeController;
use App\Controllers\Web\TourneeController;
use App\Core\Router;

return static function (Router $router): void {
    // API mobile
    $router->get('/api/v1/referentiels', [ReferentielController::class, 'index'], ['auth.api', 'debit:api']);

    // Connexion mobile
    $router->post('/api/v1/auth/code', [AuthApiController::class, 'demanderCode'], ['debit:auth']);
    $router->post('/api/v1/auth/verifier', [AuthApiController::class, 'verifier'], ['debit:auth']);
    $router->post('/api/v1/auth/deconnexion', [AuthApiController::class, 'deconnecter'], ['auth.api', 'debit:api']);

    // Agent : connexion par mot de passe
    $router->post('/api/v1/auth/connexion', [AuthApiController::class, 'connexion'], ['debit:auth']);
    $router->post('/api/v1/auth/mot-de-passe', [AuthApiController::class, 'motDePasse'], ['auth.api', 'role:agent', 'debit:auth']);

    $agent = ['auth.api', 'role:agent', 'debit:api'];
    $router->get('/api/v1/agent/tournee-du-jour', [AgentController::class, 'tourneeDuJour'], $agent);
    $router->post('/api/v1/agent/tournees/{id}/demarrer', [AgentController::class, 'demarrer'], $agent);
    $router->post('/api/v1/agent/tournees/{id}/terminer', [AgentController::class, 'terminer'], $agent);
    $router->post('/api/v1/agent/etapes/{id}/fait', [AgentController::class, 'fait'], $agent);
    $router->post('/api/v1/agent/etapes/{id}/impossible', [AgentController::class, 'impossible'], $agent);
    $router->get('/api/v1/agent/signalements/{id}/photo', [AgentController::class, 'photo'], $agent);
    $router->get('/api/v1/agent/bilan', [AgentController::class, 'bilan'], $agent);

    // Profil et notifications
    $connecte = ['auth.api', 'debit:api'];
    $router->get('/api/v1/moi', [ProfilController::class, 'voir'], $connecte);
    $router->patch('/api/v1/moi', [ProfilController::class, 'modifier'], $connecte);
    $router->get('/api/v1/notifications', [NotificationController::class, 'index'], $connecte);
    $router->post('/api/v1/appareils', [NotificationController::class, 'enregistrerAppareil'], $connecte);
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

    $router->get('/mot-de-passe', [MotDePasseController::class, 'formulaire'], ['auth.web', 'debit:web']);
    $router->post('/mot-de-passe', [MotDePasseController::class, 'changer'], ['auth.web', 'debit:auth']);

    // Lecture : superviseur (sa commune) et admin. Decisions : superviseur. Quartiers : admin.
    $lecture = ['auth.web', 'role:superviseur,admin', 'debit:web'];
    $decision = ['auth.web', 'role:superviseur', 'debit:web'];
    $admin = ['auth.web', 'role:admin', 'debit:web'];

    $router->get('/', [DashboardController::class, 'index'], $lecture);
    $router->get('/signalements', [SignalementWebController::class, 'liste'], $lecture);
    $router->get('/signalements/{id}', [SignalementWebController::class, 'voir'], $lecture);
    $router->get('/signalements/{id}/photo', [SignalementWebController::class, 'photo'], $lecture);
    $router->post('/signalements/{id}/valider', [SignalementWebController::class, 'valider'], $decision);
    $router->post('/signalements/{id}/rejeter', [SignalementWebController::class, 'rejeter'], $decision);
    $router->post('/signalements/{id}/doublon', [SignalementWebController::class, 'doublon'], $decision);
    $router->post('/signalements/{id}/revalider', [SignalementWebController::class, 'revalider'], $decision);
    $router->get('/tournees', [TourneeController::class, 'liste'], $lecture);
    $router->get('/tournees/nouvelle', [TourneeController::class, 'nouvelle'], $decision);
    $router->post('/tournees/nouvelle', [TourneeController::class, 'enregistrer'], $decision);
    $router->get('/tournees/{id}', [TourneeController::class, 'voir'], $lecture);
    $router->post('/tournees/{id}/planifier', [TourneeController::class, 'planifier'], $decision);
    $router->post('/tournees/{id}/annuler', [TourneeController::class, 'annuler'], $decision);
    $router->get('/equipes', [EquipeController::class, 'index'], $lecture);
    $router->post('/equipes', [EquipeController::class, 'creer'], $lecture);
    $router->post('/equipes/{id}', [EquipeController::class, 'modifier'], $lecture);
    $router->post('/equipes/{id}/agents', [EquipeController::class, 'ajouterAgent'], $lecture);
    $router->post('/agents/{id}/mot-de-passe', [EquipeController::class, 'motDePasse'], $lecture);
    $router->post('/agents/{id}/statut', [EquipeController::class, 'statut'], $lecture);
    $router->get('/carte', [CarteController::class, 'index'], $lecture);
    $router->get('/carte/donnees', [CarteController::class, 'donnees'], $lecture);
    $router->get('/quartiers', [QuartierController::class, 'index'], $lecture);
    $router->get('/quartiers/donnees', [QuartierController::class, 'donnees'], $lecture);
    $router->post('/quartiers', [QuartierController::class, 'ajouter'], $admin);
    $router->post('/quartiers/importer', [QuartierController::class, 'importer'], $admin);
    $router->post('/quartiers/{id}', [QuartierController::class, 'modifier'], $admin);
    $router->get('/statistiques', [StatistiqueController::class, 'index'], $lecture);
    $router->get('/statistiques/export.csv', [StatistiqueController::class, 'exporter'], $lecture);
    $router->get('/utilisateurs', [UtilisateurController::class, 'index'], $admin);
    $router->post('/utilisateurs', [UtilisateurController::class, 'creer'], $admin);
    $router->post('/utilisateurs/{id}', [UtilisateurController::class, 'modifier'], $admin);
    $router->post('/utilisateurs/{id}/statut', [UtilisateurController::class, 'statut'], $admin);
    $router->post('/utilisateurs/{id}/mot-de-passe', [UtilisateurController::class, 'motDePasse'], $admin);
    $router->get('/parametres', [ParametreController::class, 'index'], $admin);
    $router->post('/parametres', [ParametreController::class, 'enregistrer'], $admin);
    $router->post('/parametres/types', [ParametreController::class, 'ajouterType'], $admin);
    $router->post('/parametres/types/{id}', [ParametreController::class, 'modifierType'], $admin);
    $router->get('/journal', [JournalController::class, 'index'], $admin);
    $router->get('/journal/export.csv', [JournalController::class, 'exporter'], $admin);
};
