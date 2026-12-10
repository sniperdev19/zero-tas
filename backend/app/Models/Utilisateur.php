<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Utilisateur
{
    private const SELECT = 'SELECT u.*, r.code AS role, r.libelle AS role_libelle, r.acces_web, r.acces_mobile
                            FROM utilisateurs u JOIN roles r ON r.id = u.role_id';

    public static function parId(int $id): ?array
    {
        return Database::requete(self::SELECT . ' WHERE u.id = ?', [$id])->fetch() ?: null;
    }

    public static function parEmail(string $email): ?array
    {
        return Database::requete(self::SELECT . ' WHERE u.email = ?', [$email])->fetch() ?: null;
    }

    public static function parTelephone(string $telephone): ?array
    {
        return Database::requete(self::SELECT . ' WHERE u.telephone = ?', [$telephone])->fetch() ?: null;
    }

    public static function creerHabitant(string $telephone): int
    {
        $maintenant = gmdate('Y-m-d H:i:s');
        Database::requete(
            "INSERT INTO utilisateurs (role_id, nom, prenoms, telephone, consentement_le, cree_le)
             SELECT id, '', '', ?, ?, ? FROM roles WHERE code = 'habitant'",
            [$telephone, $maintenant, $maintenant]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function consentir(int $id): void
    {
        Database::requete(
            'UPDATE utilisateurs SET consentement_le = ? WHERE id = ? AND consentement_le IS NULL',
            [gmdate('Y-m-d H:i:s'), $id]
        );
    }

    public static function modifierProfil(int $id, array $champs): void
    {
        foreach (array_intersect_key($champs, ['nom' => 1, 'prenoms' => 1, 'quartier_id' => 1]) as $colonne => $valeur) {
            Database::requete("UPDATE utilisateurs SET $colonne = ? WHERE id = ?", [$valeur, $id]);
        }
    }

    public static function verrouiller(int $id): void
    {
        Database::requete('SELECT id FROM utilisateurs WHERE id = ? FOR UPDATE', [$id]);
    }

    /** Superviseurs actifs d'une commune (tous si la position est hors zone). */
    public static function superviseurs(?int $communeId): array
    {
        $sql = "SELECT u.id FROM utilisateurs u JOIN roles r ON r.id = u.role_id
                WHERE r.code = 'superviseur' AND u.statut = 'actif'";

        return Database::requete(
            $sql . ($communeId === null ? '' : ' AND u.commune_id = ?'),
            $communeId === null ? [] : [$communeId]
        )->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** Compte l'echec et verrouille au 5e. */
    public static function compterEchec(int $id, int $max, int $minutes): void
    {
        // Un verrou expire remet le compteur a zero.
        Database::requete(
            'UPDATE utilisateurs SET echecs_connexion = 0, verrouille_jusqua = NULL
             WHERE id = ? AND verrouille_jusqua <= ?',
            [$id, gmdate('Y-m-d H:i:s')]
        );
        Database::requete(
            'UPDATE utilisateurs SET echecs_connexion = LEAST(echecs_connexion + 1, 255) WHERE id = ?',
            [$id]
        );
        Database::requete(
            'UPDATE utilisateurs SET verrouille_jusqua = ? WHERE id = ? AND echecs_connexion >= ?',
            [gmdate('Y-m-d H:i:s', time() + $minutes * 60), $id, $max]
        );
    }

    public static function connexionReussie(int $id): void
    {
        Database::requete(
            'UPDATE utilisateurs SET echecs_connexion = 0, verrouille_jusqua = NULL, derniere_connexion = ?
             WHERE id = ?',
            [gmdate('Y-m-d H:i:s'), $id]
        );
    }

    /** @param bool $aChanger mot de passe provisoire, fixe par un superviseur */
    public static function definirMotDePasse(int $id, string $hache, bool $aChanger = false): void
    {
        Database::requete(
            'UPDATE utilisateurs SET mot_de_passe = ?, doit_changer_mot_de_passe = ?, echecs_connexion = 0,
                verrouille_jusqua = NULL WHERE id = ?',
            [$hache, (int) $aChanger, $id]
        );
    }

    public static function creerAgent(string $nom, string $prenoms, string $telephone, int $equipeId, string $hache): int
    {
        Database::requete(
            "INSERT INTO utilisateurs
                (role_id, nom, prenoms, telephone, mot_de_passe, doit_changer_mot_de_passe, equipe_id, cree_le)
             SELECT id, ?, ?, ?, ?, 1, ?, ? FROM roles WHERE code = 'agent'",
            [$nom, $prenoms, $telephone, $hache, $equipeId, gmdate('Y-m-d H:i:s')]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function definirStatut(int $id, string $statut): void
    {
        Database::requete('UPDATE utilisateurs SET statut = ? WHERE id = ?', [$statut, $id]);
    }


    /** Compte un rejet et renvoie le total. */
    public static function ajouterRejet(int $id): int
    {
        Database::requete(
            'UPDATE utilisateurs SET nb_signalements_rejetes = nb_signalements_rejetes + 1 WHERE id = ?',
            [$id]
        );

        return (int) Database::requete(
            'SELECT nb_signalements_rejetes FROM utilisateurs WHERE id = ?',
            [$id]
        )->fetchColumn();
    }

    public static function suspendre(int $id): bool
    {
        return Database::requete(
            "UPDATE utilisateurs SET statut = 'suspendu' WHERE id = ? AND statut = 'actif'",
            [$id]
        )->rowCount() === 1;
    }

    public static function admins(): array
    {
        return Database::requete(
            "SELECT u.id FROM utilisateurs u JOIN roles r ON r.id = u.role_id
             WHERE r.code = 'admin' AND u.statut = 'actif'"
        )->fetchAll(\PDO::FETCH_COLUMN);
    }
}
