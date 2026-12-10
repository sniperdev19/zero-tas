<?php

/**
 * Taches en ligne de commande.
 *   php bin/cron.php init-admin [email]     definit le mot de passe d'un compte web
 *   php bin/cron.php priorites|rappels|purge|push
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\HttpException;
use App\Models\Utilisateur;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\CronService;

$commande = $argv[1] ?? '';

try {
    if (in_array($commande, CronService::TACHES, true)) {
        fwrite(STDOUT, "$commande : " . json_encode((new CronService())->executer($commande)) . "\n");
        exit(0);
    }
    if ($commande !== 'init-admin') {
        fwrite(STDERR, 'Usage : php bin/cron.php init-admin [email] | ' . implode(' | ', CronService::TACHES) . "\n");
        exit(1);
    }

    $email = $argv[2] ?? 'admin@zerotas.ci';
    $compte = Utilisateur::parEmail($email);
    if ($compte === null || !$compte['acces_web']) {
        fwrite(STDERR, "Aucun compte web pour $email\n");
        exit(1);
    }

    // Lu sur l'entree standard : jamais dans un argument ni un fichier.
    fwrite(STDOUT, "Mot de passe pour $email (10 caractères minimum, la saisie est visible) : ");
    $motDePasse = rtrim((string) fgets(STDIN), "\r\n");

    Utilisateur::definirMotDePasse((int) $compte['id'], (new AuthService())->hacherMotDePasse($motDePasse));
    (new AuditService())->enregistrer('utilisateur.mot_de_passe', 'utilisateurs', $compte['id']);
    fwrite(STDOUT, "Mot de passe enregistré.\n");
} catch (HttpException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
