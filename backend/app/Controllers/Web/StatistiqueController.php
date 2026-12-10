<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\StatistiqueService;

final class StatistiqueController extends PageWeb
{
    public function index(Request $requete): Response
    {
        $service = new StatistiqueService();
        [$du, $au] = $service->periode($requete->query);

        return $this->page($requete, 'statistiques/index', [
            'titre' => 'Statistiques',
            'menu' => 'statistiques',
            'du' => $du,
            'au' => $au,
            's' => $service->tableau($du, $au, $this->commune($requete)),
        ]);
    }

    public function exporter(Request $requete): Response
    {
        $type = $requete->query['type'] ?? '';
        if (!in_array($type, StatistiqueService::EXPORTS, true)) {
            throw HttpException::introuvable();
        }
        $service = new StatistiqueService();
        [$du, $au] = $service->periode($requete->query);
        $contenu = $service->csv($type, $du, $au, $this->commune($requete));
        (new AuditService())->enregistrer(
            'statistiques.exporter',
            $type === 'tournees' ? 'tournees' : 'signalements',
            apres: ['type' => $type, 'du' => $du, 'au' => $au],
            utilisateurId: (int) $requete->utilisateur['id'],
            requete: $requete
        );

        return Response::csv($contenu, "zerotas-$type-$du-$au.csv");
    }
}
