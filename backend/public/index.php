<?php

declare(strict_types=1);

// Serveur integre de PHP (developpement) : laisser passer les fichiers statiques.
if (PHP_SAPI === 'cli-server') {
    $fichier = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($fichier) && pathinfo($fichier, PATHINFO_EXTENSION) !== 'php') {
        return false;
    }
}

$kernel = require dirname(__DIR__) . '/app/bootstrap.php';
$kernel->traiter(App\Core\Request::capturer())->envoyer();
