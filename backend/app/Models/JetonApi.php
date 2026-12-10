<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class JetonApi
{
    private const DUREE_JOURS = 30;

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
}
