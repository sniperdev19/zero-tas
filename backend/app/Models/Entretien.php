<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Requetes des taches planifiees. */
final class Entretien
{
    public static function verrouiller(string $nom): bool
    {
        return (bool) Database::requete('SELECT GET_LOCK(?, 0)', [$nom])->fetchColumn();
    }

    public static function liberer(string $nom): void
    {
        Database::requete('SELECT RELEASE_LOCK(?)', [$nom]);
    }

    /** Signalements dont le score evolue avec l'anciennete (cycle.md exemple 3). */
    public static function aNoter(): array
    {
        return Database::requete(
            "SELECT s.id, s.cree_le, s.nb_confirmations, s.taille, s.score_priorite, t.poids_priorite
             FROM signalements s JOIN types_dechets t ON t.id = s.type_dechet_id
             WHERE s.statut IN ('valide','assigne')"
        )->fetchAll();
    }

    /** Nombre de signalements en attente depuis avant $limite, par commune (null = hors zone). */
    public static function enAttenteParCommune(string $limite): array
    {
        return Database::requete(
            "SELECT q.commune_id, COUNT(*) AS nombre FROM signalements s
             LEFT JOIN quartiers q ON q.id = s.quartier_id
             WHERE s.statut = 'en_attente' AND s.cree_le < ? GROUP BY q.commune_id",
            [$limite]
        )->fetchAll();
    }

    public static function purgerCodes(string $avant): int
    {
        return Database::requete('DELETE FROM codes_otp WHERE expire_le < ?', [$avant])->rowCount();
    }

    public static function purgerJetons(string $avant): int
    {
        return Database::requete(
            'DELETE FROM jetons_api WHERE expire_le < ? OR revoque_le < ?',
            [$avant, $avant]
        )->rowCount();
    }

    /** Photos des tas ramasses avant $limite : les autres statuts gardent les leurs. */
    public static function photosPerimees(string $limite): array
    {
        return Database::requete(
            "SELECT p.id, p.chemin FROM signalement_photos p JOIN signalements s ON s.id = p.signalement_id
             WHERE s.statut = 'ramasse' AND s.ramasse_le < ?",
            [$limite]
        )->fetchAll();
    }

    public static function supprimerPhoto(int $id): void
    {
        Database::requete('DELETE FROM signalement_photos WHERE id = ?', [$id]);
    }
}
