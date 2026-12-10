<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Equipe
{
    /** @param ?int $commune null = toutes les communes (admin) */
    public static function lister(?int $commune, bool $activesSeulement = false): array
    {
        $conditions = ($commune === null ? '1 = 1' : 'commune_id = ?') . ($activesSeulement ? ' AND actif = 1' : '');

        return Database::requete(
            "SELECT * FROM equipes WHERE $conditions ORDER BY nom",
            $commune === null ? [] : [$commune]
        )->fetchAll();
    }

    public static function parId(int $id, ?int $commune, bool $verrouiller = false): ?array
    {
        return Database::requete(
            'SELECT * FROM equipes WHERE id = ?' . ($commune === null ? '' : ' AND commune_id = ?')
                . ($verrouiller ? ' FOR UPDATE' : ''),
            $commune === null ? [$id] : [$id, $commune]
        )->fetch() ?: null;
    }

    public static function nomPris(int $commune, string $nom, int $sauf = 0): bool
    {
        return (bool) Database::requete(
            'SELECT 1 FROM equipes WHERE commune_id = ? AND nom = ? AND id <> ?',
            [$commune, $nom, $sauf]
        )->fetchColumn();
    }

    public static function inserer(int $commune, array $c): int
    {
        Database::requete(
            'INSERT INTO equipes (commune_id, nom, vehicule, capacite_signalements) VALUES (?, ?, ?, ?)',
            [$commune, $c['nom'], $c['vehicule'], $c['capacite']]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function modifier(int $id, array $c): void
    {
        Database::requete(
            'UPDATE equipes SET nom = ?, vehicule = ?, capacite_signalements = ?, actif = ? WHERE id = ?',
            [$c['nom'], $c['vehicule'], $c['capacite'], $c['actif'], $id]
        );
    }

    public static function quartiers(int $equipeId): array
    {
        return Database::requete(
            'SELECT q.id, q.nom FROM equipe_quartiers eq JOIN quartiers q ON q.id = eq.quartier_id
             WHERE eq.equipe_id = ? ORDER BY q.nom',
            [$equipeId]
        )->fetchAll();
    }

    /** @param list<int> $quartiers identifiants deja controles */
    public static function definirQuartiers(int $equipeId, array $quartiers): void
    {
        Database::requete('DELETE FROM equipe_quartiers WHERE equipe_id = ?', [$equipeId]);
        foreach ($quartiers as $quartier) {
            Database::requete(
                'INSERT INTO equipe_quartiers (equipe_id, quartier_id) VALUES (?, ?)',
                [$equipeId, $quartier]
            );
        }
    }

    /** Quartiers actifs d'une commune (choix d'une equipe). */
    public static function quartiersDeLaCommune(int $commune): array
    {
        return Database::requete(
            'SELECT id, nom FROM quartiers WHERE commune_id = ? AND actif = 1 ORDER BY nom',
            [$commune]
        )->fetchAll();
    }

    public static function communes(): array
    {
        return Database::requete('SELECT id, nom FROM communes ORDER BY nom')->fetchAll();
    }

    public static function agents(int $equipeId): array
    {
        return Database::requete(
            "SELECT u.id, u.nom, u.prenoms, u.telephone, u.statut, u.derniere_connexion,
                    u.mot_de_passe IS NOT NULL AS a_un_mot_de_passe, u.doit_changer_mot_de_passe
             FROM utilisateurs u JOIN roles r ON r.id = u.role_id
             WHERE u.equipe_id = ? AND r.code = 'agent' AND u.statut <> 'supprime' ORDER BY u.nom, u.prenoms",
            [$equipeId]
        )->fetchAll();
    }

    /** Signalements valides, a planifier, dans les quartiers de l'equipe. */
    public static function aRamasser(int $equipeId): array
    {
        return Database::requete(
            "SELECT s.*, ty.libelle AS type_libelle, ty.couleur_hex, ty.poids_priorite, q.nom AS quartier
             FROM signalements s
             JOIN types_dechets ty ON ty.id = s.type_dechet_id
             JOIN quartiers q ON q.id = s.quartier_id
             JOIN equipe_quartiers eq ON eq.quartier_id = s.quartier_id AND eq.equipe_id = ?
             WHERE s.statut = 'valide'",
            [$equipeId]
        )->fetchAll();
    }

    /** Ramassages depuis $debut, delai moyen et distance par tournee (maquettes web/10 et agent/08). */
    public static function bilan(int $equipeId, string $debut): array
    {
        $etapes = Database::requete(
            "SELECT COUNT(*) AS traitees, COALESCE(SUM(te.statut = 'fait'), 0) AS ramasses,
                    AVG(IF(te.statut = 'fait', TIMESTAMPDIFF(SECOND, s.cree_le, s.ramasse_le), NULL)) AS delai
             FROM tournee_etapes te
             JOIN tournees t ON t.id = te.tournee_id
             JOIN signalements s ON s.id = te.signalement_id
             WHERE t.equipe_id = ? AND te.statut <> 'a_faire' AND te.fait_le >= ?",
            [$equipeId, $debut]
        )->fetch();
        $km = Database::requete(
            "SELECT AVG(distance_km) FROM tournees WHERE equipe_id = ? AND statut = 'terminee' AND date_prevue >= ?",
            [$equipeId, substr($debut, 0, 10)]
        )->fetchColumn();

        return [
            'ramasses' => (int) $etapes['ramasses'],
            'traitees' => (int) $etapes['traitees'],
            'delai_secondes' => $etapes['delai'] === null ? null : (float) $etapes['delai'],
            'km' => $km === null || $km === false ? null : round((float) $km, 1),
        ];
    }
}
