<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Models\Quartier;
use App\Models\Signalement;
use App\Services\StatistiqueService;

final class DashboardController extends PageWeb
{
    public function index(Request $requete): Response
    {
        $commune = $this->commune($requete);
        $debut = gmdate('Y-m-01 00:00:00');
        $mois = Signalement::chiffresDepuis($debut, '9999-12-31', $commune);
        $precedent = Signalement::chiffresDepuis(
            gmdate('Y-m-01 00:00:00', strtotime($debut . ' UTC -1 month')),
            $debut,
            $commune
        );

        return $this->page($requete, 'dashboard/index', [
            'titre' => 'Tableau de bord',
            'sousTitre' => 'Chiffres du mois en cours',
            'menu' => 'accueil',
            'carte' => true,
            'mois' => $mois,
            'taux' => StatistiqueService::taux($mois),
            'evolution' => $precedent['signales'] > 0
                ? (int) round(($mois['signales'] - $precedent['signales']) * 100 / $precedent['signales'])
                : null,
            'enRetard' => Signalement::enAttenteDepuisAvant(gmdate('Y-m-d H:i:s', time() - 48 * 3600), $commune),
            'quartiers' => Quartier::bilan($debut, $commune),
            'aValider' => Signalement::lister([], ['en_attente'], 'priorite', $commune, 3),
        ]);
    }
}
