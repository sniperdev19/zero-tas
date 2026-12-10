<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Geo;

final class Signalement
{
    /** Statuts d'un tas encore present. */
    public const OUVERTS = ['en_attente', 'valide', 'assigne'];

    private const SELECT = 'SELECT s.*, t.libelle AS type_libelle, t.couleur_hex, t.poids_priorite, q.nom AS quartier
                            FROM signalements s
                            JOIN types_dechets t ON t.id = s.type_dechet_id
                            LEFT JOIN quartiers q ON q.id = s.quartier_id';

    /** @return array{signales: int, ramasses: int, delai_secondes: ?float} */
    public static function chiffresDepuis(string $debut): array
    {
        $ligne = Database::requete(
            "SELECT COUNT(*) AS signales,
                    COALESCE(SUM(statut = 'ramasse'), 0) AS ramasses,
                    AVG(IF(statut = 'ramasse', TIMESTAMPDIFF(SECOND, cree_le, ramasse_le), NULL)) AS delai
             FROM signalements WHERE cree_le >= ?",
            [$debut]
        )->fetch();

        return [
            'signales' => (int) $ligne['signales'],
            'ramasses' => (int) $ligne['ramasses'],
            'delai_secondes' => $ligne['delai'] === null ? null : (float) $ligne['delai'],
        ];
    }

    public static function parId(int $id, bool $verrouiller = false): ?array
    {
        return Database::requete(
            self::SELECT . ' WHERE s.id = ?' . ($verrouiller ? ' FOR UPDATE' : ''),
            [$id]
        )->fetch() ?: null;
    }

    public static function dernierNumero(int $annee): int
    {
        $reference = Database::requete(
            'SELECT reference FROM signalements WHERE reference LIKE ? ORDER BY reference DESC LIMIT 1 FOR UPDATE',
            ["SIG-$annee-%"]
        )->fetchColumn();

        return $reference === false ? 0 : (int) substr($reference, -5);
    }

    public static function inserer(array $d): int
    {
        $colonnes = [
            'reference', 'habitant_id', 'quartier_id', 'type_dechet_id', 'latitude', 'longitude', 'precision_m',
            'repere', 'commentaire', 'taille', 'score_priorite', 'cree_le',
        ];
        Database::requete(
            sprintf(
                'INSERT INTO signalements (%s) VALUES (%s)',
                implode(', ', $colonnes),
                implode(', ', array_fill(0, count($colonnes), '?'))
            ),
            array_map(static fn (string $c) => $d[$c], $colonnes)
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function nombreDepuis(int $habitantId, string $debut): int
    {
        return (int) Database::requete(
            'SELECT COUNT(*) FROM signalements WHERE habitant_id = ? AND cree_le >= ?',
            [$habitantId, $debut]
        )->fetchColumn();
    }

    /** Signalements ouverts a moins de $rayonM, du plus proche au plus loin. */
    public static function ouvertsAutour(float $lat, float $lng, float $rayonM, ?string $depuis = null): array
    {
        [$dLat, $dLng] = Geo::boite($lat, $rayonM);
        $marques = implode(',', array_fill(0, count(self::OUVERTS), '?'));
        $params = [...self::OUVERTS, $lat - $dLat, $lat + $dLat, $lng - $dLng, $lng + $dLng];
        $sql = self::SELECT . " WHERE s.statut IN ($marques)
                AND s.latitude BETWEEN ? AND ? AND s.longitude BETWEEN ? AND ?";
        if ($depuis !== null) {
            $sql .= ' AND s.cree_le >= ?';
            $params[] = $depuis;
        }

        $resultats = [];
        foreach (Database::requete($sql, $params)->fetchAll() as $s) {
            $distance = Geo::distance($lat, $lng, (float) $s['latitude'], (float) $s['longitude']);
            if ($distance <= $rayonM) {
                $resultats[] = $s + ['distance_m' => $distance];
            }
        }
        usort($resultats, static fn (array $a, array $b): int => $a['distance_m'] <=> $b['distance_m']);

        return $resultats;
    }

    public static function deHabitant(int $habitantId, int $limite, int $decalage): array
    {
        return Database::requete(
            self::SELECT . ' WHERE s.habitant_id = ? ORDER BY s.cree_le DESC, s.id DESC LIMIT ? OFFSET ?',
            [$habitantId, $limite, $decalage]
        )->fetchAll();
    }

    public static function totauxHabitant(int $habitantId): array
    {
        $ligne = Database::requete(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(statut = 'ramasse'), 0) AS ramasses,
                    COALESCE(SUM(statut IN ('en_attente','valide','assigne','impossible')), 0) AS en_cours
             FROM signalements WHERE habitant_id = ?",
            [$habitantId]
        )->fetch();

        return array_map('intval', $ligne) + [
            'confirmations' => (int) Database::requete(
                'SELECT COUNT(*) FROM signalement_confirmations WHERE habitant_id = ?',
                [$habitantId]
            )->fetchColumn(),
        ];
    }

    public static function historiser(int $id, ?string $ancien, string $nouveau, ?int $auteur): void
    {
        Database::requete(
            'INSERT INTO historique_statuts (signalement_id, ancien_statut, nouveau_statut, auteur_id, cree_le)
             VALUES (?, ?, ?, ?, ?)',
            [$id, $ancien, $nouveau, $auteur, gmdate('Y-m-d H:i:s')]
        );
    }

    public static function historique(int $id): array
    {
        return Database::requete(
            'SELECT ancien_statut, nouveau_statut, commentaire, cree_le
             FROM historique_statuts WHERE signalement_id = ? ORDER BY cree_le, id',
            [$id]
        )->fetchAll();
    }

    /** Tournee planifiee ou en cours qui contient le signalement. */
    public static function tourneeActive(int $id): ?array
    {
        return Database::requete(
            "SELECT t.date_prevue, e.nom AS equipe FROM tournee_etapes te
             JOIN tournees t ON t.id = te.tournee_id
             JOIN equipes e ON e.id = t.equipe_id
             WHERE te.signalement_id = ? AND t.statut IN ('planifiee','en_cours') LIMIT 1",
            [$id]
        )->fetch() ?: null;
    }

    public static function aConfirme(int $id, int $habitantId): bool
    {
        return (bool) Database::requete(
            'SELECT 1 FROM signalement_confirmations WHERE signalement_id = ? AND habitant_id = ?',
            [$id, $habitantId]
        )->fetchColumn();
    }

    public static function ajouterConfirmation(int $id, int $habitantId): void
    {
        Database::requete(
            'INSERT INTO signalement_confirmations (signalement_id, habitant_id, cree_le) VALUES (?, ?, ?)',
            [$id, $habitantId, gmdate('Y-m-d H:i:s')]
        );
        Database::requete('UPDATE signalements SET nb_confirmations = nb_confirmations + 1 WHERE id = ?', [$id]);
    }

    public static function definirScore(int $id, int $score): void
    {
        Database::requete('UPDATE signalements SET score_priorite = ? WHERE id = ?', [$score, $id]);
    }
}
