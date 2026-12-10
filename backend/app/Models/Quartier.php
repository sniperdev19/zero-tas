<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Quartier
{
    public static function actifs(): array
    {
        return Database::requete(
            'SELECT id, commune_id, nom, centre_lat, centre_lng, contour_geojson FROM quartiers WHERE actif = 1'
        )->fetchAll();
    }

    public static function estActif(int $id): bool
    {
        return (bool) Database::requete('SELECT 1 FROM quartiers WHERE id = ? AND actif = 1', [$id])->fetchColumn();
    }
}
