<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Liste des comptes pour l'administrateur (maquette web/11). */
final class Annuaire
{
    /** Onglet => condition SQL (constantes, jamais de saisie). */
    public const ONGLETS = [
        'tous' => ['Tous', "u.statut <> 'supprime'"],
        'habitants' => ['Habitants', "r.code = 'habitant' AND u.statut <> 'supprime'"],
        'agents' => ['Agents', "r.code = 'agent' AND u.statut <> 'supprime'"],
        'superviseurs' => ['Superviseurs', "r.code = 'superviseur' AND u.statut <> 'supprime'"],
        'admins' => ['Administrateurs', "r.code = 'admin' AND u.statut <> 'supprime'"],
        'suspendus' => ['Suspendus', "u.statut = 'suspendu'"],
    ];

    private const DEPUIS = 'FROM utilisateurs u
        JOIN roles r ON r.id = u.role_id
        LEFT JOIN equipes e ON e.id = u.equipe_id
        LEFT JOIN quartiers q ON q.id = u.quartier_id
        LEFT JOIN communes c ON c.id = u.commune_id';

    /** @return array<string, int> onglet => nombre de comptes */
    public static function compter(string $recherche): array
    {
        [$filtre, $params] = self::recherche($recherche);
        $colonnes = [];
        foreach (self::ONGLETS as $cle => [, $condition]) {
            $colonnes[] = "COALESCE(SUM($condition), 0) AS $cle";
        }

        return array_map('intval', Database::requete(
            'SELECT ' . implode(', ', $colonnes) . ' ' . self::DEPUIS . " WHERE $filtre",
            $params
        )->fetch());
    }

    public static function lister(string $onglet, string $recherche, int $page, int $parPage): array
    {
        [$filtre, $params] = self::recherche($recherche);
        $condition = self::ONGLETS[$onglet][1];
        $debut = ($page - 1) * $parPage;

        return Database::requete(
            'SELECT u.id, u.nom, u.prenoms, u.telephone, u.email, u.statut, u.derniere_connexion,
                    u.nb_signalements_rejetes, r.code AS role, r.libelle AS role_libelle,
                    e.nom AS equipe, q.nom AS quartier, c.nom AS commune '
                . self::DEPUIS . " WHERE $condition AND $filtre
                ORDER BY u.nom, u.prenoms, u.id LIMIT $parPage OFFSET $debut",
            $params
        )->fetchAll();
    }

    /** @return array{0: string, 1: array} */
    private static function recherche(string $texte): array
    {
        if ($texte === '') {
            return ['1 = 1', []];
        }
        $motif = static fn (string $v): string => '%' . addcslashes($v, '%_\\') . '%';
        $sql = "CONCAT(u.nom, ' ', u.prenoms) LIKE ?";
        $params = [$motif($texte)];
        // « 07 00 00 » : les numeros sont stockes sans espaces.
        $chiffres = preg_replace('/[\s.\-]/', '', $texte);
        if (preg_match('/^\+?\d{2,}$/D', $chiffres)) {
            $sql .= ' OR u.telephone LIKE ?';
            $params[] = $motif($chiffres);
        }

        return ["($sql)", $params];
    }

    public static function emailPris(string $email, int $sauf = 0): bool
    {
        return (bool) Database::requete('SELECT 1 FROM utilisateurs WHERE email = ? AND id <> ?', [$email, $sauf])->fetchColumn();
    }

    public static function telephonePris(string $telephone, int $sauf = 0): bool
    {
        return (bool) Database::requete('SELECT 1 FROM utilisateurs WHERE telephone = ? AND id <> ?', [$telephone, $sauf])->fetchColumn();
    }

    /** Superviseur ou administrateur, mot de passe provisoire. */
    public static function creer(string $role, array $c, string $hache): int
    {
        Database::requete(
            'INSERT INTO utilisateurs
                (role_id, nom, prenoms, telephone, email, mot_de_passe, doit_changer_mot_de_passe, commune_id, cree_le)
             SELECT id, ?, ?, ?, ?, ?, 1, ?, ? FROM roles WHERE code = ?',
            [$c['nom'], $c['prenoms'], $c['telephone'], $c['email'], $hache, $c['commune_id'], gmdate('Y-m-d H:i:s'), $role]
        );

        return (int) Database::pdo()->lastInsertId();
    }

    public static function modifier(int $id, array $c): void
    {
        Database::requete(
            'UPDATE utilisateurs SET nom = ?, prenoms = ?, telephone = ?, email = ?, commune_id = ? WHERE id = ?',
            [$c['nom'], $c['prenoms'], $c['telephone'], $c['email'], $c['commune_id'], $id]
        );
    }

    /** Verrouille les administrateurs actifs : deux admins ne peuvent pas se suspendre en meme temps. */
    public static function adminsActifsVerrouilles(): int
    {
        return count(Database::requete(
            "SELECT u.id FROM utilisateurs u JOIN roles r ON r.id = u.role_id
             WHERE r.code = 'admin' AND u.statut = 'actif' FOR UPDATE"
        )->fetchAll());
    }

    /** Une reactivation redonne sa chance au compte : compteurs remis a zero. */
    public static function reactiver(int $id): void
    {
        Database::requete(
            "UPDATE utilisateurs SET statut = 'actif', nb_signalements_rejetes = 0, echecs_connexion = 0,
                verrouille_jusqua = NULL WHERE id = ?",
            [$id]
        );
    }
}
