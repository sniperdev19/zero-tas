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

    public static function definirMotDePasse(int $id, string $hache): void
    {
        Database::requete(
            'UPDATE utilisateurs SET mot_de_passe = ?, echecs_connexion = 0, verrouille_jusqua = NULL WHERE id = ?',
            [$hache, $id]
        );
    }
}
