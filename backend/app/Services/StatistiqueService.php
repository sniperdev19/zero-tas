<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Signalement;
use App\Models\Statistique;

final class StatistiqueService
{
    private const JOURS_PAR_DEFAUT = 30;
    private const JOURS_MAXIMUM = 366;
    public const EXPORTS = ['signalements', 'tournees', 'quartiers'];

    /** Chiffres du mois affiches sur l'ecran de connexion. */
    public function resumeDuMois(): array
    {
        $c = Signalement::chiffresDepuis(gmdate('Y-m-01 00:00:00'));

        return [
            'signales' => $c['signales'],
            'taux' => ($taux = self::taux($c)) === null ? '–' : $taux . ' %',
            'delai' => self::jours($c['delai_secondes']),
        ];
    }

    /** Taux de ramassage : ramasses / valides (memoire.md §7). */
    public static function taux(array $c): ?int
    {
        return $c['valides'] > 0 ? (int) round($c['ramasses'] * 100 / $c['valides']) : null;
    }

    public static function jours(?float $secondes): string
    {
        return $secondes === null ? '–' : number_format($secondes / 86400, 1, ',', ' ') . ' j';
    }

    /**
     * Periode demandee, ramenee a des valeurs sures : 30 jours par defaut, un an au plus.
     *
     * @return array{0: string, 1: string} du, au (Y-m-d)
     */
    public function periode(array $saisie): array
    {
        $lire = static function (mixed $v): ?\DateTimeImmutable {
            if (!is_string($v)) {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);

            return $date !== false && $date->format('Y-m-d') === $v ? $date : null;
        };
        $au = $lire($saisie['au'] ?? null) ?? new \DateTimeImmutable(gmdate('Y-m-d'));
        $du = $lire($saisie['du'] ?? null) ?? $au->modify('-' . (self::JOURS_PAR_DEFAUT - 1) . ' days');
        if ($du > $au) {
            [$du, $au] = [$au, $du];
        }
        $du = max($du, $au->modify('-' . (self::JOURS_MAXIMUM - 1) . ' days'));

        return [$du->format('Y-m-d'), $au->format('Y-m-d')];
    }

    /** Tout l'ecran (maquette web/12). Les cartes portent sur les signalements crees dans la periode. */
    public function tableau(string $du, string $au, ?int $commune): array
    {
        $duree = (new \DateTimeImmutable($du))->diff(new \DateTimeImmutable($au))->days + 1;
        $duPrecedent = (new \DateTimeImmutable($du))->modify("-$duree days")->format('Y-m-d');
        $chiffres = Signalement::chiffresDepuis("$du 00:00:00", $this->lendemain($au), $commune);
        $avant = Signalement::chiffresDepuis("$duPrecedent 00:00:00", "$du 00:00:00", $commune);

        $signales = Statistique::signalesParJour($du, $au, $commune);
        $ramasses = Statistique::ramassesParJour($du, $au, $commune);
        $jours = [];
        for ($jour = new \DateTimeImmutable($du); $jour->format('Y-m-d') <= $au; $jour = $jour->modify('+1 day')) {
            $cle = $jour->format('Y-m-d');
            $jours[$cle] = ['signales' => (int) ($signales[$cle] ?? 0), 'ramasses' => (int) ($ramasses[$cle] ?? 0)];
        }

        return $chiffres + Statistique::complement($du, $au, $commune) + [
            'taux' => self::taux($chiffres),
            'evolution' => $avant['signales'] > 0
                ? (int) round(($chiffres['signales'] - $avant['signales']) * 100 / $avant['signales'])
                : null,
            'jours' => $jours,
            'types' => Statistique::parType($du, $au, $commune),
            'quartiers' => Statistique::parQuartier($du, $au, $commune),
        ];
    }

    /** CSV lisible par Excel : separateur « ; », BOM, cellules neutralisees. */
    public function csv(string $type, string $du, string $au, ?int $commune): string
    {
        $lignes = match ($type) {
            'signalements' => Statistique::exportSignalements($du, $au, $commune),
            'tournees' => Statistique::exportTournees($du, $au, $commune),
            'quartiers' => array_map(static fn (array $q): array => [
                'quartier' => $q['quartier'],
                'signales' => $q['signales'],
                'valides' => $q['valides'],
                'ramasses' => $q['ramasses'],
                'taux_pourcent' => self::taux($q),
                'delai_moyen_jours' => $q['delai'] === null ? null : number_format($q['delai'] / 86400, 1, ',', ''),
            ], Statistique::parQuartier($du, $au, $commune)),
        };

        return CsvService::ecrire($lignes);
    }

    private function lendemain(string $jour): string
    {
        return (new \DateTimeImmutable($jour))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }
}
