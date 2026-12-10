<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Quartier;
use App\Services\QuartierAdminService;

final class QuartierController extends PageWeb
{
    public function index(Request $requete): Response
    {
        return $this->ecran($requete);
    }

    public function donnees(Request $requete): Response
    {
        return Response::succes(array_map(static fn (array $q): array => [
            'nom' => $q['nom'],
            'lat' => (float) $q['centre_lat'],
            'lng' => (float) $q['centre_lng'],
            'contour' => $q['contour_geojson'] === null ? null : json_decode($q['contour_geojson'], true),
        ], Quartier::bilan(gmdate('Y-m-01 00:00:00'), $this->commune($requete))));
    }

    public function ajouter(Request $requete): Response
    {
        return $this->agir($requete, function (QuartierAdminService $service) use ($requete): string {
            $service->ajouter($requete->utilisateur, $this->saisie($requete), $requete);

            return 'Quartier ajouté.';
        });
    }

    public function modifier(Request $requete): Response
    {
        return $this->agir($requete, function (QuartierAdminService $service) use ($requete): string {
            $service->modifier((int) $requete->params['id'], $this->saisie($requete), $requete);

            return 'Quartier modifié.';
        });
    }

    public function importer(Request $requete): Response
    {
        return $this->agir($requete, static function (QuartierAdminService $service) use ($requete): string {
            $fichier = $requete->fichier('contours')
                ?? throw HttpException::validation(['contours' => 'Choisissez un fichier .geojson.']);

            return $service->importer($fichier, $requete);
        });
    }

    private function agir(Request $requete, \Closure $action): Response
    {
        try {
            $message = $action(new QuartierAdminService());
        } catch (HttpException $e) {
            if ($e->statut !== 422) {
                throw $e;
            }

            return $this->ecran($requete, implode(' ', $e->champs), 422);
        }

        return $this->revenir('/quartiers', $message);
    }

    private function saisie(Request $requete): array
    {
        return [
            'nom' => mb_scrub(trim($requete->champ('nom'))),
            'centre_lat' => trim($requete->champ('centre_lat')),
            'centre_lng' => trim($requete->champ('centre_lng')),
            'actif' => $requete->champ('actif') === '1' ? 1 : 0,
        ];
    }

    private function ecran(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $quartiers = Quartier::bilan(gmdate('Y-m-01 00:00:00'), $this->commune($requete));
        $demande = (int) ($requete->params['id'] ?? $requete->query['modifier'] ?? 0);

        return $this->page($requete, 'quartiers/index', [
            'titre' => 'Quartiers',
            'sousTitre' => count($quartiers) . ' quartier(s)',
            'menu' => 'quartiers',
            'carte' => true,
            'quartiers' => $quartiers,
            'edition' => array_values(array_filter($quartiers, static fn ($q) => (int) $q['id'] === $demande))[0] ?? null,
            'erreur' => $erreur,
        ], $statut);
    }
}
