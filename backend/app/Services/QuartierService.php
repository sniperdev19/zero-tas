<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Geo;
use App\Models\Quartier;

/** Quartier deduit de la position : contour, sinon centre le plus proche a moins de 1,5 km. */
final class QuartierService
{
    private const DISTANCE_MAX_M = 1500;

    public function trouver(float $lat, float $lng, ?array $quartiers = null): ?array
    {
        $quartiers ??= Quartier::actifs();

        foreach ($quartiers as $q) {
            if ($q['contour_geojson'] !== null && $this->contient(json_decode($q['contour_geojson'], true), $lat, $lng)) {
                return $q;
            }
        }

        $proche = null;
        $min = self::DISTANCE_MAX_M;
        foreach ($quartiers as $q) {
            // Un quartier au contour connu ne capte pas les points hors de son contour.
            if ($q['contour_geojson'] !== null) {
                continue;
            }
            $d = Geo::distance($lat, $lng, (float) $q['centre_lat'], (float) $q['centre_lng']);
            if ($d <= $min) {
                [$proche, $min] = [$q, $d];
            }
        }

        return $proche;
    }

    private function contient(mixed $geojson, float $lat, float $lng): bool
    {
        if (!is_array($geojson)) {
            return false;
        }
        $geometrie = $geojson['geometry'] ?? $geojson;
        $polygones = match ($geometrie['type'] ?? '') {
            'Polygon' => [$geometrie['coordinates']],
            'MultiPolygon' => $geometrie['coordinates'],
            default => [],
        };
        foreach ($polygones as $anneaux) {
            if ($this->dansAnneau($anneaux[0], $lat, $lng)) {
                return true;
            }
        }

        return false;
    }

    /** Lancer de rayon ; en GeoJSON un point s'ecrit [longitude, latitude]. */
    private function dansAnneau(array $points, float $lat, float $lng): bool
    {
        $dedans = false;
        for ($i = 0, $j = count($points) - 1; $i < count($points); $j = $i++) {
            [$xi, $yi] = $points[$i];
            [$xj, $yj] = $points[$j];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $dedans = !$dedans;
            }
        }

        return $dedans;
    }
}
