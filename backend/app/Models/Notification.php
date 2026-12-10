<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Notification
{
    public static function inserer(
        int $utilisateurId,
        ?int $signalementId,
        string $titre,
        string $message,
        string $canal = 'interne'
    ): int {
        Database::requete(
            'INSERT INTO notifications (utilisateur_id, signalement_id, canal, titre, message, cree_le)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$utilisateurId, $signalementId, $canal, $titre, $message, gmdate('Y-m-d H:i:s')]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Push pas encore partis, a un appareil actif d'un compte actif.
     *
     * @param ?list<int> $ids null = tous ceux de la periode [depuis, jusque]
     */
    public static function aEnvoyer(?array $ids, string $depuis, string $jusque): array
    {
        $sql = "SELECT n.id, n.signalement_id, n.titre, n.message, a.jeton_push
                FROM notifications n
                JOIN utilisateurs u ON u.id = n.utilisateur_id AND u.statut = 'actif'
                JOIN appareils_push a ON a.utilisateur_id = n.utilisateur_id AND a.actif = 1
                WHERE n.canal = 'push' AND n.envoye = 0 AND n.cree_le >= ? AND n.cree_le <= ?";
        $params = [$depuis, $jusque];
        if ($ids !== null) {
            $sql .= ' AND n.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        return Database::requete($sql . ' ORDER BY n.id LIMIT 500', $params)->fetchAll();
    }

    public static function marquerEnvoyee(int $id): void
    {
        Database::requete('UPDATE notifications SET envoye = 1 WHERE id = ?', [$id]);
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
