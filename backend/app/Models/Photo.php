<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Photo
{
    public static function inserer(int $signalementId, string $type, array $fichier, int $auteurId): void
    {
        Database::requete(
            'INSERT INTO signalement_photos (signalement_id, type_photo, chemin, mime, taille_octets, ajoute_par, cree_le)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $signalementId, $type, $fichier['chemin'], $fichier['mime'], $fichier['taille_octets'], $auteurId,
                gmdate('Y-m-d H:i:s'),
            ]
        );
    }

    public static function dernier(int $signalementId, string $type): ?array
    {
        return Database::requete(
            'SELECT * FROM signalement_photos WHERE signalement_id = ? AND type_photo = ? ORDER BY id DESC LIMIT 1',
            [$signalementId, $type]
        )->fetch() ?: null;
    }

    public static function types(int $signalementId): array
    {
        return Database::requete(
            'SELECT DISTINCT type_photo FROM signalement_photos WHERE signalement_id = ?',
            [$signalementId]
        )->fetchAll(\PDO::FETCH_COLUMN);
    }
}
