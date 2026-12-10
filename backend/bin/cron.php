<?php

/**
 * Taches en ligne de commande.
 *   php bin/cron.php init-admin [email]   definit le mot de passe d'un compte web
 * Les taches planifiees (priorites, rappels, purge) arrivent en phase 5.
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

if (($argv[1] ?? '') !== 'init-admin') {
    fwrite(STDERR, "Usage : php bin/cron.php init-admin [email]\n");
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

try {
    Utilisateur::definirMotDePasse((int) $compte['id'], (new AuthService())->hacherMotDePasse($motDePasse));
} catch (HttpException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

(new AuditService())->enregistrer('utilisateur.mot_de_passe', 'utilisateurs', $compte['id']);
fwrite(STDOUT, "Mot de passe enregistré.\n");
