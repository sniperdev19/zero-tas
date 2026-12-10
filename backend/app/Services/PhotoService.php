<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use Intervention\Image\ImageManager;

/** Controle, re-encodage (sans EXIF) et rangement des photos hors du dossier public. */
final class PhotoService
{
    private const OCTETS_MAX = 5 * 1024 * 1024;
    private const PIXELS_MAX = 40_000_000;
    private const COTE_MAX = 1600;
    private const QUALITE = 80;
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** @return array{chemin: string, mime: string, taille_octets: int} */
    public function enregistrer(string $source): array
    {
        $refus = static fn (string $message): HttpException => HttpException::validation(['photo' => $message]);

        if (!is_file($source) || filesize($source) > self::OCTETS_MAX) {
            throw $refus('La photo ne doit pas dépasser 5 Mo.');
        }
        // Le vrai type est lu dans le fichier, jamais dans ce qu'annonce le client.
        if (!in_array((new \finfo(FILEINFO_MIME_TYPE))->file($source), self::TYPES, true)) {
            throw $refus('Formats acceptés : JPEG, PNG ou WebP.');
        }
        $dimensions = @getimagesize($source);
        if ($dimensions === false || $dimensions[0] * $dimensions[1] > self::PIXELS_MAX) {
            throw $refus('Image illisible ou trop grande.');
        }

        try {
            // read() applique l'orientation EXIF ; le re-encodage supprime les metadonnees.
            $jpeg = ImageManager::gd()->read($source)
                ->scaleDown(self::COTE_MAX, self::COTE_MAX)
                ->toJpeg(self::QUALITE)
                ->toString();
        } catch (\Intervention\Image\Exceptions\DecoderException) {
            throw $refus('Image illisible.');
        }

        $dossier = gmdate('Y/m');
        if (!is_dir($this->absolu($dossier))) {
            mkdir($this->absolu($dossier), 0750, true);
        }
        $chemin = $dossier . '/' . bin2hex(random_bytes(16)) . '.jpg';
        file_put_contents($this->absolu($chemin), $jpeg);

        return ['chemin' => $chemin, 'mime' => 'image/jpeg', 'taille_octets' => strlen($jpeg)];
    }

    public function lire(string $chemin): ?string
    {
        $fichier = $this->absolu($chemin);

        return is_file($fichier) ? (string) file_get_contents($fichier) : null;
    }

    public function supprimer(string $chemin): void
    {
        if (is_file($this->absolu($chemin))) {
            unlink($this->absolu($chemin));
        }
    }

    public function absolu(string $chemin): string
    {
        return BASE_PATH . '/storage/photos/' . $chemin;
    }
}
