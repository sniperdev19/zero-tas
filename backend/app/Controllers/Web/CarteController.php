<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Format;
use App\Core\Request;
use App\Core\Response;
use App\Models\Referentiel;
use App\Models\Signalement;

final class CarteController extends PageWeb
{
    public const STATUTS = ['en_attente', 'valide', 'assigne', 'impossible', 'ramasse'];

    public function index(Request $requete): Response
    {
        $points = $this->points($requete);

        return $this->page($requete, 'carte/index', [
            'titre' => 'Carte des signalements',
            'sousTitre' => count(array_filter($points, static fn ($s) => $s['statut'] !== 'ramasse'))
                . ' signalement(s) ouvert(s)',
            'menu' => 'carte',
            'carte' => true,
            'comptes' => array_count_values(array_column($points, 'statut')),
            'types' => Referentiel::typesDechets(),
            'quartiers' => Referentiel::quartiers(),
        ]);
    }

    /** Points lus par la carte (meme origine, session). Aucune donnee sur les auteurs. */
    public function donnees(Request $requete): Response
    {
        $base = $requete->base;

        return Response::succes(array_map(static fn (array $s): array => [
            'id' => (int) $s['id'],
            'reference' => $s['reference'],
            'statut' => $s['statut'],
            'libelle_statut' => Format::STATUTS[$s['statut']],
            'type' => $s['type_libelle'],
            'couleur' => $s['couleur_hex'],
            'quartier_id' => $s['quartier_id'] === null ? null : (int) $s['quartier_id'],
            'quartier' => $s['quartier'] ?? 'Hors zone',
            'age' => Format::ilYA($s['cree_le']),
            'lat' => (float) $s['latitude'],
            'lng' => (float) $s['longitude'],
            'lien' => "$base/signalements/{$s['id']}",
            'photo' => "$base/signalements/{$s['id']}/photo",
        ], $this->points($requete)));
    }

    private function points(Request $requete): array
    {
        // Les ramasses sont limites au mois en cours pour garder la carte lisible.
        return Signalement::pourCarte($this->commune($requete), gmdate('Y-m-01 00:00:00'));
    }
}
