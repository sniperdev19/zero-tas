<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class JetonApi
{
    private const DUREE_JOURS = 30;

    /** Le jeton en clair n'est renvoye qu'ici, une seule fois. */
    public static function creer(int $utilisateurId, string $appareil): string
    {
        $jeton = bin2hex(random_bytes(32));
        Database::requete(
            'INSERT INTO jetons_api (utilisateur_id, jeton_hash, appareil, expire_le, cree_le) VALUES (?, ?, ?, ?, ?)',
            [
                $utilisateurId, hash('sha256', $jeton), $appareil,
                gmdate('Y-m-d H:i:s', time() + self::DUREE_JOURS * 86400), gmdate('Y-m-d H:i:s'),
            ]
        );

        return $jeton;
    }

    public static function revoquer(string $jeton): void
    {
        Database::requete(
            'UPDATE jetons_api SET revoque_le = ? WHERE jeton_hash = ? AND revoque_le IS NULL',
            [gmdate('Y-m-d H:i:s'), hash('sha256', $jeton)]
        );
    }

    /** Utilisateur du jeton valide, avec prolongation de 30 jours glissants. */
    public static function utilisateur(string $jeton): ?array
    {
        $maintenant = gmdate('Y-m-d H:i:s');
        $ligne = Database::requete(
            "SELECT j.id AS jeton_id, u.id FROM jetons_api j
             JOIN utilisateurs u ON u.id = j.utilisateur_id
             JOIN roles r ON r.id = u.role_id
             WHERE j.jeton_hash = ? AND j.revoque_le IS NULL AND j.expire_le > ?
               AND u.statut = 'actif' AND r.acces_mobile = 1",
            [hash('sha256', $jeton), $maintenant]
        )->fetch();

        if ($ligne === false) {
            return null;
        }
        Database::requete(
            'UPDATE jetons_api SET derniere_utilisation = ?, expire_le = ? WHERE id = ?',
            [$maintenant, gmdate('Y-m-d H:i:s', time() + self::DUREE_JOURS * 86400), $ligne['jeton_id']]
        );

        return Utilisateur::parId((int) $ligne['id']);
    }


    public static function revoquerTous(int $utilisateurId): void
    {
        Database::requete(
            'UPDATE jetons_api SET revoque_le = ? WHERE utilisateur_id = ? AND revoque_le IS NULL',
            [gmdate('Y-m-d H:i:s'), $utilisateurId]
        );
    }
}
