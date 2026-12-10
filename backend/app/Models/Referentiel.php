<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Referentiel
{
    public static function typesDechets(): array
    {
        return Database::requete(
            'SELECT id, code, libelle, couleur_hex FROM types_dechets WHERE actif = 1 ORDER BY id'
        )->fetchAll();
    }

    public static function typeDechet(int $id): ?array
    {
        return Database::requete(
            'SELECT id, libelle, poids_priorite FROM types_dechets WHERE id = ? AND actif = 1',
            [$id]
        )->fetch() ?: null;
    }

    public static function quartiers(): array
    {
        return Database::requete(
            'SELECT id, nom, centre_lat, centre_lng FROM quartiers WHERE actif = 1 ORDER BY nom'
        )->fetchAll();
    }

    public static function parametres(array $cles): array
    {
        $marques = implode(',', array_fill(0, count($cles), '?'));

        return Database::requete("SELECT cle, valeur FROM parametres WHERE cle IN ($marques)", $cles)
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
    }
}
