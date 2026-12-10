<?php

declare(strict_types=1);

namespace App\Core;

final class Logger
{
    public static function erreur(\Throwable $e): void
    {
        self::ecrire('app-' . gmdate('Y-m-d') . '.log', sprintf(
            "%s: %s dans %s:%d\n%s",
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        ));
    }

    public static function ecrire(string $fichier, string $message): void
    {
        $ligne = '[' . gmdate('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
        $dossier = BASE_PATH . '/storage/logs';
        // Absent apres un clonage : storage/ n'est pas versionne.
        if (!is_dir($dossier)) {
            @mkdir($dossier, 0750, true);
        }
        $chemin = $dossier . '/' . $fichier;
        if (@file_put_contents($chemin, $ligne, FILE_APPEND | LOCK_EX) === false) {
            error_log($ligne);
        }
    }
}
