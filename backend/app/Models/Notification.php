<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Notification
{
    public static function inserer(int $utilisateurId, ?int $signalementId, string $titre, string $message): void
    {
        Database::requete(
            "INSERT INTO notifications (utilisateur_id, signalement_id, canal, titre, message, cree_le)
             VALUES (?, ?, 'interne', ?, ?, ?)",
            [$utilisateurId, $signalementId, $titre, $message, gmdate('Y-m-d H:i:s')]
        );
    }

    public static function pour(int $utilisateurId, int $limite = 50): array
    {
        return Database::requete(
            'SELECT id, signalement_id, titre, message, lu_le, cree_le FROM notifications
             WHERE utilisateur_id = ? ORDER BY cree_le DESC, id DESC LIMIT ?',
            [$utilisateurId, $limite]
        )->fetchAll();
    }

    public static function nonLues(int $utilisateurId): int
    {
        return (int) Database::requete(
            'SELECT COUNT(*) FROM notifications WHERE utilisateur_id = ? AND lu_le IS NULL',
            [$utilisateurId]
        )->fetchColumn();
    }

    /** Faux si la notification n'appartient pas a l'utilisateur. */
    public static function lire(int $utilisateurId, ?int $id = null): bool
    {
        if ($id !== null) {
            $existe = Database::requete(
                'SELECT 1 FROM notifications WHERE id = ? AND utilisateur_id = ?',
                [$id, $utilisateurId]
            )->fetchColumn();
            if (!$existe) {
                return false;
            }
        }
        Database::requete(
            'UPDATE notifications SET lu_le = ? WHERE utilisateur_id = ? AND lu_le IS NULL'
            . ($id !== null ? ' AND id = ?' : ''),
            $id !== null ? [gmdate('Y-m-d H:i:s'), $utilisateurId, $id] : [gmdate('Y-m-d H:i:s'), $utilisateurId]
        );

        return true;
    }
}
