<?php

declare(strict_types=1);

namespace App\Core;

/** Limite de debit par fenetre fixe, stockee dans storage/cache. */
final class RateLimiter
{
    public static function autoriser(string $cle, int $max, int $fenetre = 60): bool
    {
        $dossier = BASE_PATH . '/storage/cache/debit';
        if (!is_dir($dossier)) {
            mkdir($dossier, 0750, true);
        }

        $fichier = fopen($dossier . '/' . hash('sha256', $cle), 'c+');
        flock($fichier, LOCK_EX);
        [$debut, $nombre] = array_map('intval', array_pad(explode(' ', (string) fgets($fichier)), 2, 0));

        if (time() - $debut >= $fenetre) {
            $debut = time();
            $nombre = 0;
        }
        $nombre++;

        ftruncate($fichier, 0);
        rewind($fichier);
        fwrite($fichier, $debut . ' ' . $nombre);
        flock($fichier, LOCK_UN);
        fclose($fichier);

        return $nombre <= $max;
    }
}
