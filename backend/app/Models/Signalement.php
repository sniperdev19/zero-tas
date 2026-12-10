<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Signalement
{
    /** @return array{signales: int, ramasses: int, delai_secondes: ?float} */
    public static function chiffresDepuis(string $debut): array
    {
        $ligne = Database::requete(
            "SELECT COUNT(*) AS signales,
                    COALESCE(SUM(statut = 'ramasse'), 0) AS ramasses,
                    AVG(IF(statut = 'ramasse', TIMESTAMPDIFF(SECOND, cree_le, ramasse_le), NULL)) AS delai
             FROM signalements WHERE cree_le >= ?",
            [$debut]
        )->fetch();

        return [
            'signales' => (int) $ligne['signales'],
            'ramasses' => (int) $ligne['ramasses'],
            'delai_secondes' => $ligne['delai'] === null ? null : (float) $ligne['delai'],
        ];
    }
}
