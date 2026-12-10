<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Appareils inscrits aux notifications push. */
final class Appareil
{
    /** Un telephone reutilise passe au nouveau compte. */
    public static function enregistrer(int $utilisateurId, string $jeton, string $plateforme): void
    {
        Database::requete(
            'INSERT INTO appareils_push (utilisateur_id, jeton_push, plateforme, cree_le) VALUES (?, ?, ?, ?) AS n
             ON DUPLICATE KEY UPDATE utilisateur_id = n.utilisateur_id, plateforme = n.plateforme, actif = 1',
            [$utilisateurId, $jeton, $plateforme, gmdate('Y-m-d H:i:s')]
        );
    }

    public static function aUnAppareil(int $utilisateurId): bool
    {
        return (bool) Database::requete(
            'SELECT 1 FROM appareils_push WHERE utilisateur_id = ? AND actif = 1 LIMIT 1',
            [$utilisateurId]
        )->fetchColumn();
    }

    public static function desactiver(string $jeton, ?int $utilisateurId = null): void
    {
        Database::requete(
            'UPDATE appareils_push SET actif = 0 WHERE jeton_push = ?'
                . ($utilisateurId === null ? '' : ' AND utilisateur_id = ?'),
            $utilisateurId === null ? [$jeton] : [$jeton, $utilisateurId]
        );
    }

    public static function desactiverTous(int $utilisateurId): void
    {
        Database::requete('UPDATE appareils_push SET actif = 0 WHERE utilisateur_id = ?', [$utilisateurId]);
    }
}
