<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PrioriteService;
use PHPUnit\Framework\TestCase;

/** Donnees de controle de memoire.md §6.1. */
final class PrioriteServiceTest extends TestCase
{
    private const PARAMETRES = [
        'priorite_points_par_jour' => '5', 'priorite_plafond_jours' => '14',
        'priorite_points_confirmation' => '10', 'priorite_plafond_confirmations' => '5',
        'priorite_bonus_taille' => '{"petit":0,"moyen":5,"gros":15}',
    ];

    private function cas(int $jours, int $confirmations, int $poids, string $taille): array
    {
        return [
            // Heure tardive : seuls les jours calendaires comptent.
            'cree_le' => (new \DateTimeImmutable('2026-12-10'))->modify("-$jours days")->format('Y-m-d') . ' 23:45:00',
            'nb_confirmations' => $confirmations,
            'poids_priorite' => $poids,
            'taille' => $taille,
        ];
    }

    public function testCasDeControle(): void
    {
        $service = new PrioriteService();
        $jour = new \DateTimeImmutable('2026-12-10');
        $cas = ['A' => $this->cas(6, 2, 20, 'gros'), 'B' => $this->cas(20, 0, 10, 'moyen'), 'C' => $this->cas(1, 0, 5, 'petit')];
        foreach ($cas as $nom => &$s) {
            $s += ['nom' => $nom, 'score_priorite' => $service->calculer($s, self::PARAMETRES, $jour)];
        }
        unset($s);

        self::assertSame([85, 85, 10], array_column($cas, 'score_priorite'));
        self::assertSame(['B', 'A', 'C'], array_column($service->trier(array_values($cas)), 'nom'));
    }

    public function testPlafondDesConfirmations(): void
    {
        $score = (new PrioriteService())->calculer(
            $this->cas(0, 12, 0, 'petit'),
            self::PARAMETRES,
            new \DateTimeImmutable('2026-12-10')
        );

        self::assertSame(50, $score);
    }
}
