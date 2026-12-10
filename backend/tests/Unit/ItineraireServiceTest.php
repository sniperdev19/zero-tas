<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ItineraireService;
use PHPUnit\Framework\TestCase;

/** Donnees de controle memoire.md §6.2. */
final class ItineraireServiceTest extends TestCase
{
    private const DEPOT = [6.8190, -5.2740];
    private const POINTS = [
        46 => [6.8290, -5.2690],
        44 => [6.8350, -5.2610],
        47 => [6.8330, -5.2840],
        45 => [6.8240, -5.2570],
        53 => [6.8275, -5.2655],
    ];

    public function testPlusProcheVoisin(): void
    {
        $s = new ItineraireService();
        $route = $s->plusProcheVoisin(self::DEPOT, self::POINTS);
        $metres = $s->longueur(self::DEPOT, $route, self::POINTS);

        self::assertSame([46, 53, 44, 45, 47], $route);
        self::assertSame(8.99, round($metres / 1000, 2));
        self::assertSame(11.68, $s->estimationKm($metres));
    }

    public function testDeuxOpt(): void
    {
        $s = new ItineraireService();
        $route = $s->optimiser(self::DEPOT, self::POINTS);
        $metres = $s->longueur(self::DEPOT, $route, self::POINTS);

        self::assertSame([45, 44, 53, 46, 47], $route);
        self::assertSame(8.27, round($metres / 1000, 2));
        self::assertSame(10.75, $s->estimationKm($metres));
    }

    public function testRouteVideOuAUnPoint(): void
    {
        $s = new ItineraireService();

        self::assertSame([], $s->optimiser(self::DEPOT, []));
        self::assertSame(0.0, $s->longueur(self::DEPOT, [], []));
        self::assertSame([9], $s->optimiser(self::DEPOT, [9 => [6.82, -5.27]]));
    }
}
