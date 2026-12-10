<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Lecture du journal d'audit. Aucune ecriture ici : la table est en insertion seule. */
final class Journal
{
    private const DEPUIS = 'FROM journal_audit j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id';

    /** @param array{auteur: string, action: string, entite: string, du: string, au: string} $f */
    private static function condition(array $f): array
    {
        $sql = ['1 = 1'];
        $params = [];
        if ($f['auteur'] === 'systeme') {
            $sql[] = 'j.utilisateur_id IS NULL';
        } elseif ($f['auteur'] !== '') {
            $sql[] = 'j.utilisateur_id = ?';
            $params[] = (int) $f['auteur'];
        }
        foreach (['action', 'entite'] as $colonne) {
            if ($f[$colonne] !== '') {
                $sql[] = "j.$colonne = ?";
                $params[] = $f[$colonne];
            }
        }
        if ($f['du'] !== '') {
            $sql[] = 'j.cree_le >= ?';
            $params[] = $f['du'] . ' 00:00:00';
        }
        if ($f['au'] !== '') {
            $sql[] = 'j.cree_le <= ?';
            $params[] = $f['au'] . ' 23:59:59';
        }

        return [implode(' AND ', $sql), $params];
    }

    public static function compter(array $filtres): int
    {
        [$sql, $params] = self::condition($filtres);

        return (int) Database::requete('SELECT COUNT(*) ' . self::DEPUIS . " WHERE $sql", $params)->fetchColumn();
    }

    public static function lister(array $filtres, int $limite, int $debut = 0): array
    {
        [$sql, $params] = self::condition($filtres);

        return Database::requete(
            'SELECT j.cree_le, j.utilisateur_id, u.nom, u.prenoms, j.action, j.entite, j.entite_id,
                    j.ancienne_valeur, j.nouvelle_valeur, j.ip ' . self::DEPUIS
                . " WHERE $sql ORDER BY j.id DESC LIMIT $limite OFFSET $debut",
            $params
        )->fetchAll();
    }

    public static function actions(): array
    {
        return Database::requete('SELECT DISTINCT action FROM journal_audit ORDER BY action')->fetchAll(\PDO::FETCH_COLUMN);
    }

    public static function entites(): array
    {
        return Database::requete('SELECT DISTINCT entite FROM journal_audit ORDER BY entite')->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** Comptes ayant au moins une ligne. */
    public static function auteurs(): array
    {
        return Database::requete(
            'SELECT u.id, u.nom, u.prenoms, u.telephone FROM utilisateurs u
             WHERE EXISTS (SELECT 1 FROM journal_audit j WHERE j.utilisateur_id = u.id)
             ORDER BY u.nom, u.prenoms'
        )->fetchAll();
    }
}
