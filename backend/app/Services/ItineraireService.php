<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Geo;

/** Ordre de ramassage (architecture.md §5.2) : plus proche voisin puis 2-opt. Service pur. */
final class ItineraireService
{
    /** Facteur « route » applique a la distance a vol d'oiseau (memoire.md §5 n°5). */
    private const FACTEUR_ROUTE = 1.3;

    /**
     * @param array{0: float, 1: float} $depot
     * @param array<int, array{0: float, 1: float}> $points identifiant => [lat, lng]
     * @return list<int>
     */
    public function plusProcheVoisin(array $depot, array $points): array
    {
        $route = [];
        $courant = $depot;
        $reste = $points;
        while ($reste !== []) {
            $id = array_key_first($reste);
            $min = INF;
            foreach ($reste as $cle => $point) {
                $d = $this->distance($courant, $point);
                if ($d < $min) {
                    [$min, $id] = [$d, $cle];
                }
            }
            $route[] = $id;
            $courant = $reste[$id];
            unset($reste[$id]);
        }

        return $route;
    }

    /** @return list<int> */
    public function optimiser(array $depot, array $points): array
    {
        $route = $this->plusProcheVoisin($depot, $points);
        $ameliore = true;
        while ($ameliore) {
            $ameliore = false;
            for ($i = 0; $i < count($route) - 1; $i++) {
                for ($j = $i + 1; $j < count($route); $j++) {
                    $essai = array_merge(
                        array_slice($route, 0, $i),
                        array_reverse(array_slice($route, $i, $j - $i + 1)),
                        array_slice($route, $j + 1)
                    );
                    if ($this->longueur($depot, $essai, $points) < $this->longueur($depot, $route, $points) - 1e-9) {
                        $route = $essai;
                        $ameliore = true;
                    }
                }
            }
        }

        return $route;
    }

    /** Boucle depot -> points -> depot, en metres a vol d'oiseau. */
    public function longueur(array $depot, array $route, array $points): float
    {
        $total = 0.0;
        $courant = $depot;
        foreach ($route as $id) {
            $total += $this->distance($courant, $points[$id]);
            $courant = $points[$id];
        }

        return $total + ($route === [] ? 0.0 : $this->distance($courant, $depot));
    }

    public function estimationKm(float $metres): float
    {
        return round($metres * self::FACTEUR_ROUTE / 1000, 2);
    }

    private function distance(array $a, array $b): float
    {
        return Geo::distance($a[0], $a[1], $b[0], $b[1]);
    }
}
