<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Chiffres d'une periode, dans la portee : sa commune et les tas hors zone. */
final class Statistique
{
    private const DEPUIS = 'FROM signalements s
        LEFT JOIN quartiers q ON q.id = s.quartier_id
        JOIN types_dechets t ON t.id = s.type_dechet_id';

    /** @param ?int $commune null = toutes les communes (admin) */
    private static function portee(?int $commune): array
    {
        return $commune === null ? ['1 = 1', []] : ['(q.commune_id = ? OR s.quartier_id IS NULL)', [$commune]];
    }

    private static function lignes(string $debutSql, string $finSql, string $du, string $au, ?int $commune): array
    {
        [$sql, $params] = self::portee($commune);

        return Database::requete(
            "$debutSql " . self::DEPUIS . " WHERE s.cree_le >= ? AND s.cree_le <= ? AND $sql $finSql",
            ["$du 00:00:00", "$au 23:59:59", ...$params]
        )->fetchAll();
    }

    /** Ecartes et habitants distincts parmi les signalements crees sur la periode. */
    public static function complement(string $du, string $au, ?int $commune): array
    {
        return self::lignes(
            "SELECT COALESCE(SUM(s.statut IN ('rejete','doublon')), 0) AS ecartes,
                    COUNT(DISTINCT s.habitant_id) AS habitants",
            '',
            $du,
            $au,
            $commune
        )[0];
    }

    public static function parType(string $du, string $au, ?int $commune): array
    {
        return self::lignes(
            'SELECT t.libelle, t.couleur_hex, COUNT(*) AS nombre',
            'GROUP BY t.id, t.libelle, t.couleur_hex ORDER BY nombre DESC, t.libelle',
            $du,
            $au,
            $commune
        );
    }

    public static function parQuartier(string $du, string $au, ?int $commune): array
    {
        return self::lignes(
            "SELECT COALESCE(q.nom, 'Hors zone') AS quartier, COUNT(*) AS signales,
                    COALESCE(SUM(s.statut IN ('valide','assigne','ramasse','impossible')), 0) AS valides,
                    COALESCE(SUM(s.statut = 'ramasse'), 0) AS ramasses,
                    AVG(IF(s.statut = 'ramasse', TIMESTAMPDIFF(SECOND, s.cree_le, s.ramasse_le), NULL)) AS delai",
            'GROUP BY q.id, q.nom ORDER BY delai DESC, signales DESC',
            $du,
            $au,
            $commune
        );
    }

    /** @return array<string, int> jour => nombre de signalements crees */
    public static function signalesParJour(string $du, string $au, ?int $commune): array
    {
        return array_column(self::lignes(
            'SELECT DATE(s.cree_le) AS jour, COUNT(*) AS nombre',
            'GROUP BY DATE(s.cree_le)',
            $du,
            $au,
            $commune
        ), 'nombre', 'jour');
    }

    /** @return array<string, int> jour => nombre de tas ramasses ce jour-la */
    public static function ramassesParJour(string $du, string $au, ?int $commune): array
    {
        [$sql, $params] = self::portee($commune);

        return array_column(Database::requete(
            'SELECT DATE(s.ramasse_le) AS jour, COUNT(*) AS nombre ' . self::DEPUIS
                . " WHERE s.statut = 'ramasse' AND s.ramasse_le >= ? AND s.ramasse_le <= ? AND $sql
                    GROUP BY DATE(s.ramasse_le)",
            ["$du 00:00:00", "$au 23:59:59", ...$params]
        )->fetchAll(), 'nombre', 'jour');
    }

    /** Sans le nom ni le telephone des habitants (minimisation). */
    public static function exportSignalements(string $du, string $au, ?int $commune): array
    {
        return self::lignes(
            "SELECT s.reference, s.cree_le, s.statut, t.libelle AS type, s.taille,
                    COALESCE(q.nom, 'Hors zone') AS quartier, s.latitude, s.longitude, s.repere, s.commentaire,
                    s.score_priorite, s.nb_confirmations, s.motif_rejet, s.valide_le, s.ramasse_le",
            'ORDER BY s.cree_le',
            $du,
            $au,
            $commune
        );
    }

    public static function exportTournees(string $du, string $au, ?int $commune): array
    {
        $condition = $commune === null ? '' : ' AND e.commune_id = ?';

        return Database::requete(
            "SELECT t.reference AS tournee, t.date_prevue, e.nom AS equipe, t.statut AS statut_tournee,
                    t.distance_km, te.ordre, s.reference AS signalement, te.statut AS statut_etape, te.motif,
                    te.fait_le
             FROM tournees t
             JOIN equipes e ON e.id = t.equipe_id
             JOIN tournee_etapes te ON te.tournee_id = t.id
             JOIN signalements s ON s.id = te.signalement_id
             WHERE t.date_prevue BETWEEN ? AND ?$condition ORDER BY t.date_prevue, t.id, te.ordre",
            $commune === null ? [$du, $au] : [$du, $au, $commune]
        )->fetchAll();
    }
}
