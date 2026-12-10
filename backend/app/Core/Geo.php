<?php

declare(strict_types=1);

namespace App\Core;

final class Geo
{
    private const RAYON_TERRE_M = 6371000;

    /** Distance a vol d'oiseau en metres (Haversine). */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::RAYON_TERRE_M * asin(min(1.0, sqrt($a)));
    }

    /** Demi-cotes, en degres, d'une boite contenant le cercle (prefiltre sur l'index). */
    public static function boite(float $lat, float $rayonM): array
    {
        $dLat = rad2deg($rayonM / self::RAYON_TERRE_M);

        return [$dLat * 1.01, $dLat / max(0.01, cos(deg2rad($lat))) * 1.01];
    }
}
