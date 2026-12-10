<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Geo;

final class Signalement
{
    /** Statuts d'un tas encore present. */
    public const OUVERTS = ['en_attente', 'valide', 'assigne'];

    /** Portee du back-office : sa commune, plus les tas hors zone. */
    private const DANS_COMMUNE = '(q.commune_id = ? OR s.quartier_id IS NULL)';

    private const SELECT = 'SELECT s.*, t.libelle AS type_libelle, t.couleur_hex, t.poids_priorite, q.nom AS quartier
                            FROM signalements s
                            JOIN types_dechets t ON t.id = s.type_dechet_id
                            LEFT JOIN quartiers q ON q.id = s.quartier_id';

    /**
     * Chiffres des signalements crees sur la periode [debut, fin[.
     *
     * @return array{signales: int, valides: int, ramasses: int, delai_secondes: ?float}
     */
    public static function chiffresDepuis(string $debut, string $fin = '9999-12-31', ?int $commune = null): array
    {
        [$sql, $params] = self::portee($commune);
        $ligne = Database::requete(
            "SELECT COUNT(*) AS signales,
                    COALESCE(SUM(s.statut IN ('valide','assigne','ramasse','impossible')), 0) AS valides,
                    COALESCE(SUM(s.statut = 'ramasse'), 0) AS ramasses,
                    AVG(IF(s.statut = 'ramasse', TIMESTAMPDIFF(SECOND, s.cree_le, s.ramasse_le), NULL)) AS delai
             FROM signalements s LEFT JOIN quartiers q ON q.id = s.quartier_id
             WHERE s.cree_le >= ? AND s.cree_le < ? AND $sql",
            [$debut, $fin, ...$params]
        )->fetch();

        return [
            'signales' => (int) $ligne['signales'],
            'valides' => (int) $ligne['valides'],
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
        return self::autour($lat, $lng, $rayonM, self::OUVERTS, $depuis);
    }

    /** Signalements de ces statuts a moins de $rayonM, du plus proche au plus loin. */
    public static function autour(
        float $lat,
        float $lng,
        float $rayonM,
        array $statuts,
        ?string $depuis = null
    ): array {
        [$dLat, $dLng] = Geo::boite($lat, $rayonM);
        $marques = implode(',', array_fill(0, count($statuts), '?'));
        $params = [...$statuts, $lat - $dLat, $lat + $dLat, $lng - $dLng, $lng + $dLng];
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

    public static function historiser(
        int $id,
        ?string $ancien,
        string $nouveau,
        ?int $auteur,
        ?string $commentaire = null
    ): void {
        Database::requete(
            'INSERT INTO historique_statuts
                (signalement_id, ancien_statut, nouveau_statut, auteur_id, commentaire, cree_le)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $ancien, $nouveau, $auteur, $commentaire, gmdate('Y-m-d H:i:s')]
        );
    }

    /** Reserve a SignalementService::changerStatut : seul point d'entree des changements de statut. */
    public static function modifierStatut(int $id, string $statut, array $colonnes): void
    {
        $autorisees = ['valide_par', 'valide_le', 'motif_rejet', 'doublon_de_id', 'ramasse_par', 'ramasse_le'];
        $colonnes = array_intersect_key($colonnes, array_flip($autorisees));
        $affectations = array_map(static fn (string $c): string => ", $c = ?", array_keys($colonnes));
        Database::requete(
            'UPDATE signalements SET statut = ?' . implode('', $affectations) . ' WHERE id = ?',
            [$statut, ...array_values($colonnes), $id]
        );
    }

    /** @return list<int> habitants qui ont confirme le tas */
    public static function confirmateurs(int $id): array
    {
        return array_map('intval', Database::requete(
            'SELECT habitant_id FROM signalement_confirmations WHERE signalement_id = ?',
            [$id]
        )->fetchAll(\PDO::FETCH_COLUMN));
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


    /** @param ?int $commune null = toutes les communes (admin) */
    public static function dansPortee(int $id, ?int $commune, bool $verrouiller = false): ?array
    {
        [$sql, $params] = self::portee($commune);

        return Database::requete(
            self::SELECT . " WHERE s.id = ? AND $sql" . ($verrouiller ? ' FOR UPDATE' : ''),
            [$id, ...$params]
        )->fetch() ?: null;
    }

    public static function parReference(string $reference, ?int $commune): ?array
    {
        [$sql, $params] = self::portee($commune);

        return Database::requete(self::SELECT . " WHERE s.reference = ? AND $sql", [$reference, ...$params])
            ->fetch() ?: null;
    }

    /** @return array{0: string, 1: array} condition SQL et parametres */
    private static function portee(?int $commune): array
    {
        return $commune === null ? ['1 = 1', []] : [self::DANS_COMMUNE, [$commune]];
    }

    private static function filtrer(array $f, ?int $commune): array
    {
        [$sql, $params] = self::portee($commune);
        $conditions = [$sql];
        foreach (['quartier_id', 'type_dechet_id', 'taille'] as $colonne) {
            if (!empty($f[$colonne])) {
                $conditions[] = "s.$colonne = ?";
                $params[] = $f[$colonne];
            }
        }
        if (!empty($f['du'])) {
            $conditions[] = 's.cree_le >= ?';
            $params[] = $f['du'] . ' 00:00:00';
        }
        if (!empty($f['au'])) {
            $conditions[] = 's.cree_le <= ?';
            $params[] = $f['au'] . ' 23:59:59';
        }
        if (!empty($f['q'])) {
            $conditions[] = '(s.reference LIKE ? OR q.nom LIKE ?)';
            $motif = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($params, $motif, $motif);
        }

        return [implode(' AND ', $conditions), $params];
    }

    /** Nombre par statut, avec les memes filtres que la liste (hors statut). */
    public static function compterParStatut(array $filtres, ?int $commune): array
    {
        [$sql, $params] = self::filtrer($filtres, $commune);

        return array_map('intval', Database::requete(
            "SELECT s.statut, COUNT(*) FROM signalements s
             LEFT JOIN quartiers q ON q.id = s.quartier_id WHERE $sql GROUP BY s.statut",
            $params
        )->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    public static function lister(
        array $filtres,
        array $statuts,
        string $tri,
        ?int $commune,
        int $limite,
        int $decalage = 0
    ): array {
        [$sql, $params] = self::filtrer($filtres, $commune);
        if ($statuts !== []) {
            $sql .= ' AND s.statut IN (' . implode(',', array_fill(0, count($statuts), '?')) . ')';
            array_push($params, ...$statuts);
        }
        // Liste blanche : le tri ne vient jamais tel quel de l'URL.
        $ordre = $tri === 'date' ? 's.cree_le DESC, s.id DESC' : 's.score_priorite DESC, s.cree_le, s.id';

        return Database::requete(
            "SELECT s.*, t.libelle AS type_libelle, t.couleur_hex, t.poids_priorite, q.nom AS quartier,
                    u.nom AS auteur_nom, u.prenoms AS auteur_prenoms
             FROM signalements s
             JOIN types_dechets t ON t.id = s.type_dechet_id
             JOIN utilisateurs u ON u.id = s.habitant_id
             LEFT JOIN quartiers q ON q.id = s.quartier_id
             WHERE $sql ORDER BY $ordre LIMIT ? OFFSET ?",
            [...$params, $limite, $decalage]
        )->fetchAll();
    }

    /** Points de la carte : tas encore presents, et ramasses depuis $debutRamasses. */
    public static function pourCarte(?int $commune, string $debutRamasses): array
    {
        [$sql, $params] = self::portee($commune);

        return Database::requete(
            self::SELECT . " WHERE $sql AND (s.statut IN ('en_attente','valide','assigne','impossible')
                OR (s.statut = 'ramasse' AND s.ramasse_le >= ?))
             ORDER BY s.cree_le DESC LIMIT 2000",
            [...$params, $debutRamasses]
        )->fetchAll();
    }

    public static function enAttenteDepuisAvant(string $limite, ?int $commune): int
    {
        [$sql, $params] = self::portee($commune);

        return (int) Database::requete(
            "SELECT COUNT(*) FROM signalements s LEFT JOIN quartiers q ON q.id = s.quartier_id
             WHERE s.statut = 'en_attente' AND s.cree_le < ? AND $sql",
            [$limite, ...$params]
        )->fetchColumn();
    }

    /** Historique avec le nom des auteurs, confirmations comprises (back-office). */
    public static function journalComplet(int $id): array
    {
        return Database::requete(
            "SELECT h.nouveau_statut AS statut, h.commentaire, h.cree_le, u.nom, u.prenoms
             FROM historique_statuts h LEFT JOIN utilisateurs u ON u.id = h.auteur_id WHERE h.signalement_id = ?
             UNION ALL
             SELECT 'confirmation', NULL, c.cree_le, u.nom, u.prenoms
             FROM signalement_confirmations c JOIN utilisateurs u ON u.id = c.habitant_id WHERE c.signalement_id = ?
             ORDER BY cree_le",
            [$id, $id]
        )->fetchAll();
    }
}
