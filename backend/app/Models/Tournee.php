<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Tournee
{
    private const SELECT = 'SELECT t.*, e.nom AS equipe, e.vehicule, e.capacite_signalements, e.commune_id,
                (SELECT COUNT(*) FROM tournee_etapes x WHERE x.tournee_id = t.id) AS nb_etapes,
                (SELECT COUNT(*) FROM tournee_etapes x WHERE x.tournee_id = t.id AND x.statut <> \'a_faire\')
                    AS nb_traitees
            FROM tournees t JOIN equipes e ON e.id = t.equipe_id';

    private const SELECT_ETAPE = 'SELECT te.id AS etape_id, te.tournee_id, te.ordre, te.statut AS etape_statut,
                te.motif, te.fait_le,
                s.*, ty.libelle AS type_libelle, ty.couleur_hex, ty.poids_priorite, q.nom AS quartier
            FROM tournee_etapes te
            JOIN signalements s ON s.id = te.signalement_id
            JOIN types_dechets ty ON ty.id = s.type_dechet_id
            LEFT JOIN quartiers q ON q.id = s.quartier_id';

    /** @param ?int $commune null = toutes les communes (admin) */
    public static function parId(int $id, ?int $commune = null, bool $verrouiller = false): ?array
    {
        [$sql, $params] = self::portee($commune);

        return Database::requete(
            self::SELECT . " WHERE t.id = ? AND $sql" . ($verrouiller ? ' FOR UPDATE' : ''),
            [$id, ...$params]
        )->fetch() ?: null;
    }

    public static function lister(?int $commune, array $statuts, ?string $date, int $equipeId, int $limite = 100): array
    {
        [$sql, $params] = self::portee($commune);
        if ($statuts !== []) {
            $sql .= ' AND t.statut IN (' . implode(',', array_fill(0, count($statuts), '?')) . ')';
            array_push($params, ...$statuts);
        }
        if ($date !== null) {
            $sql .= ' AND t.date_prevue = ?';
            $params[] = $date;
        }
        if ($equipeId > 0) {
            $sql .= ' AND t.equipe_id = ?';
            $params[] = $equipeId;
        }

        return Database::requete(
            self::SELECT . " WHERE $sql ORDER BY t.date_prevue DESC, t.id DESC LIMIT ?",
            [...$params, $limite]
        )->fetchAll();
    }

    /** Chiffres du jour, brouillons et annulees exclus (maquette web/06). */
    public static function chiffresDuJour(?int $commune, string $jour): array
    {
        $chiffres = ['tournees' => 0, 'etapes' => 0, 'traitees' => 0, 'distance_km' => 0.0];
        foreach (self::lister($commune, ['planifiee', 'en_cours', 'terminee'], $jour, 0) as $t) {
            $chiffres['tournees']++;
            $chiffres['etapes'] += (int) $t['nb_etapes'];
            $chiffres['traitees'] += (int) $t['nb_traitees'];
            $chiffres['distance_km'] += (float) $t['distance_km'];
        }

        return $chiffres;
    }

    /** Autre tournee planifiee ou en cours de l'equipe ce jour-la. */
    public static function activeDeLEquipe(int $equipeId, string $date): ?array
    {
        return Database::requete(
            self::SELECT . " WHERE t.equipe_id = ? AND t.date_prevue = ? AND t.statut IN ('planifiee','en_cours')
                             LIMIT 1",
            [$equipeId, $date]
        )->fetch() ?: null;
    }

    /** En cours (meme d'un jour passe), sinon celle du jour : a faire d'abord, puis terminee. */
    public static function duJour(int $equipeId, string $jour): ?array
    {
        return Database::requete(
            self::SELECT . " WHERE t.equipe_id = ?
                AND (t.statut = 'en_cours' OR (t.date_prevue = ? AND t.statut IN ('planifiee','terminee')))
             ORDER BY FIELD(t.statut, 'en_cours', 'planifiee', 'terminee'), t.id DESC LIMIT 1",
            [$equipeId, $jour]
        )->fetch() ?: null;
    }

    /** Dernieres tournees terminees de l'equipe (profil agent). */
    public static function dernieresTerminees(int $equipeId, int $limite = 5): array
    {
        return Database::requete(
            self::SELECT . " WHERE t.equipe_id = ? AND t.statut = 'terminee'
                             ORDER BY t.date_prevue DESC, t.id DESC LIMIT ?",
            [$equipeId, $limite]
        )->fetchAll();
    }

    public static function dernierNumero(int $annee): int
    {
        $reference = Database::requete(
            'SELECT reference FROM tournees WHERE reference LIKE ? ORDER BY reference DESC LIMIT 1 FOR UPDATE',
            ["TRN-$annee-%"]
        )->fetchColumn();

        return $reference === false ? 0 : (int) substr($reference, -4);
    }

    public static function inserer(array $d): int
    {
        Database::requete(
            'INSERT INTO tournees (reference, equipe_id, date_prevue, depart_lat, depart_lng, distance_km,
                cree_par, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $d['reference'], $d['equipe_id'], $d['date_prevue'], $d['depart_lat'], $d['depart_lng'],
                $d['distance_km'], $d['cree_par'], gmdate('Y-m-d H:i:s'),
            ]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function ajouterEtape(int $tourneeId, int $signalementId, int $ordre): void
    {
        Database::requete(
            'INSERT INTO tournee_etapes (tournee_id, signalement_id, ordre) VALUES (?, ?, ?)',
            [$tourneeId, $signalementId, $ordre]
        );
    }

    public static function changerStatut(int $id, string $statut): void
    {
        $horodatage = ['en_cours' => 'demarree_le', 'terminee' => 'terminee_le'][$statut] ?? null;
        Database::requete(
            'UPDATE tournees SET statut = ?' . ($horodatage === null ? '' : ", $horodatage = ?") . ' WHERE id = ?',
            $horodatage === null ? [$statut, $id] : [$statut, gmdate('Y-m-d H:i:s'), $id]
        );
    }

    /** Etapes dans l'ordre, avec le signalement (id = signalement, etape_id = etape). */
    public static function etapes(int $tourneeId): array
    {
        return Database::requete(self::SELECT_ETAPE . ' WHERE te.tournee_id = ? ORDER BY te.ordre', [$tourneeId])
            ->fetchAll();
    }

    /** Etape d'une tournee de cette equipe (brouillons exclus), ou null. */
    public static function etapeDeLEquipe(int $etapeId, int $equipeId): ?array
    {
        return Database::requete(
            "SELECT te.* FROM tournee_etapes te JOIN tournees t ON t.id = te.tournee_id
             WHERE te.id = ? AND t.equipe_id = ? AND t.statut <> 'brouillon'",
            [$etapeId, $equipeId]
        )->fetch() ?: null;
    }

    public static function etape(int $etapeId, bool $verrouiller = false): ?array
    {
        return Database::requete(
            'SELECT * FROM tournee_etapes WHERE id = ?' . ($verrouiller ? ' FOR UPDATE' : ''),
            [$etapeId]
        )->fetch() ?: null;
    }

    public static function traiterEtape(int $etapeId, string $statut, ?string $motif): void
    {
        Database::requete(
            'UPDATE tournee_etapes SET statut = ?, motif = ?, fait_le = ? WHERE id = ?',
            [$statut, $motif, gmdate('Y-m-d H:i:s'), $etapeId]
        );
    }

    /** Vrai si le signalement figure dans une tournee de l'equipe qui n'est ni brouillon ni annulee. */
    public static function signalementDeLEquipe(int $signalementId, int $equipeId): bool
    {
        return (bool) Database::requete(
            "SELECT 1 FROM tournee_etapes te JOIN tournees t ON t.id = te.tournee_id
             WHERE te.signalement_id = ? AND t.equipe_id = ? AND t.statut IN ('planifiee','en_cours','terminee')
             LIMIT 1",
            [$signalementId, $equipeId]
        )->fetchColumn();
    }

    /** @return array{0: string, 1: array} */
    private static function portee(?int $commune): array
    {
        return $commune === null ? ['1 = 1', []] : ['e.commune_id = ?', [$commune]];
    }
}
