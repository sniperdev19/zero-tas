<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Referentiel;
use App\Models\Signalement;

final class DoublonService
{
    /** Signalements ouverts et recents autour d'une position, du plus proche au plus loin. */
    public function chercher(float $lat, float $lng): array
    {
        $p = Referentiel::parametres(['rayon_doublon_m', 'fenetre_doublon_jours']);
        $depuis = gmdate('Y-m-d H:i:s', time() - (int) $p['fenetre_doublon_jours'] * 86400);

        return Signalement::ouvertsAutour($lat, $lng, (float) $p['rayon_doublon_m'], $depuis);
    }
}
