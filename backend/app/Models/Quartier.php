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

    public static function tous(): array
    {
        return Database::requete('SELECT * FROM quartiers')->fetchAll();
    }

    public static function parId(int $id): ?array
    {
        return Database::requete('SELECT * FROM quartiers WHERE id = ?', [$id])->fetch() ?: null;
    }

    public static function estActif(int $id): bool
    {
        return (bool) Database::requete('SELECT 1 FROM quartiers WHERE id = ? AND actif = 1', [$id])->fetchColumn();
    }

    public static function nomPris(string $nom, ?int $sauf): bool
    {
        return (bool) Database::requete(
            'SELECT 1 FROM quartiers WHERE nom = ? AND id <> ?',
            [$nom, $sauf ?? 0]
        )->fetchColumn();
    }

    public static function premiereCommune(): int
    {
        return (int) Database::requete('SELECT MIN(id) FROM communes')->fetchColumn();
    }

    public static function inserer(int $commune, array $c): int
    {
        Database::requete(
            'INSERT INTO quartiers (commune_id, nom, centre_lat, centre_lng, actif, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
            [$commune, $c['nom'], $c['centre_lat'], $c['centre_lng'], $c['actif'], gmdate('Y-m-d H:i:s')]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function modifier(int $id, array $c): void
    {
        Database::requete(
            'UPDATE quartiers SET nom = ?, centre_lat = ?, centre_lng = ?, actif = ? WHERE id = ?',
            [$c['nom'], $c['centre_lat'], $c['centre_lng'], $c['actif'], $id]
        );
    }

    public static function definirContour(int $id, string $geojson): void
    {
        Database::requete('UPDATE quartiers SET contour_geojson = ? WHERE id = ?', [$geojson, $id]);
    }

    /** Quartiers avec leur equipe et les chiffres des signalements depuis $debut. */
    public static function bilan(string $debut, ?int $commune): array
    {
        $lignes = Database::requete(
            "SELECT q.*,
                    (SELECT GROUP_CONCAT(e.nom ORDER BY e.nom SEPARATOR ', ') FROM equipe_quartiers eq
                     JOIN equipes e ON e.id = eq.equipe_id WHERE eq.quartier_id = q.id) AS equipes,
                    COUNT(s.id) AS signales,
                    COALESCE(SUM(s.statut IN ('valide','assigne','ramasse','impossible')), 0) AS valides,
                    COALESCE(SUM(s.statut = 'ramasse'), 0) AS ramasses
             FROM quartiers q
             LEFT JOIN signalements s ON s.quartier_id = q.id AND s.cree_le >= ?"
            . ($commune === null ? '' : ' WHERE q.commune_id = ?')
            . ' GROUP BY q.id ORDER BY signales DESC, q.nom',
            $commune === null ? [$debut] : [$debut, $commune]
        )->fetchAll();

        return array_map(static function (array $q): array {
            foreach (['signales', 'valides', 'ramasses'] as $c) {
                $q[$c] = (int) $q[$c];
            }

            return $q;
        }, $lignes);
    }
}
