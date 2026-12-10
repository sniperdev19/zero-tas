<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Signalement;

final class StatistiqueService
{
    /** Chiffres du mois affiches sur l'ecran de connexion. */
    public function resumeDuMois(): array
    {
        $c = Signalement::chiffresDepuis(gmdate('Y-m-01 00:00:00'));

        return [
            'signales' => $c['signales'],
            'taux' => ($taux = self::taux($c)) === null ? '–' : $taux . ' %',
            'delai' => $c['delai_secondes'] === null
                ? '–'
                : number_format($c['delai_secondes'] / 86400, 1, ',', ' ') . ' j',
        ];
    }


    /** Taux de ramassage : ramasses / valides (memoire.md §7). */
    public static function taux(array $c): ?int
    {
        return $c['valides'] > 0 ? (int) round($c['ramasses'] * 100 / $c['valides']) : null;
    }
}
