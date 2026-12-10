<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Ecriture des parametres et des types de dechets (maquette web/13). */
final class Reglage
{
    /** @return array<string, string> cle => valeur */
    public static function tous(bool $verrouiller = false): array
    {
        return Database::requete('SELECT cle, valeur FROM parametres' . ($verrouiller ? ' FOR UPDATE' : ''))
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public static function modifier(string $cle, string $valeur): void
    {
        Database::requete('UPDATE parametres SET valeur = ? WHERE cle = ?', [$valeur, $cle]);
    }

    public static function types(): array
    {
        return Database::requete('SELECT * FROM types_dechets ORDER BY id')->fetchAll();
    }

    public static function type(int $id): ?array
    {
        return Database::requete('SELECT * FROM types_dechets WHERE id = ? FOR UPDATE', [$id])->fetch() ?: null;
    }

    public static function typesActifs(int $sauf): int
    {
        return (int) Database::requete('SELECT COUNT(*) FROM types_dechets WHERE actif = 1 AND id <> ?', [$sauf])->fetchColumn();
    }

    public static function codePris(string $code): bool
    {
        return (bool) Database::requete('SELECT 1 FROM types_dechets WHERE code = ?', [$code])->fetchColumn();
    }

    public static function ajouterType(array $c): int
    {
        Database::requete(
            'INSERT INTO types_dechets (code, libelle, poids_priorite, couleur_hex, actif) VALUES (?, ?, ?, ?, ?)',
            [$c['code'], $c['libelle'], $c['poids_priorite'], $c['couleur_hex'], $c['actif']]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function modifierType(int $id, array $c): void
    {
        Database::requete(
            'UPDATE types_dechets SET libelle = ?, poids_priorite = ?, couleur_hex = ?, actif = ? WHERE id = ?',
            [$c['libelle'], $c['poids_priorite'], $c['couleur_hex'], $c['actif'], $id]
        );
    }
}
