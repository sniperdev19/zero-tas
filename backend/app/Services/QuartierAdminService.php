<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Validator;
use App\Models\Quartier;

/** Gestion des quartiers par l'administrateur : saisie et import des contours. */
final class QuartierAdminService
{
    private const OCTETS_MAX = 2 * 1024 * 1024;

    public function __construct(
        private readonly QuartierService $quartiers = new QuartierService(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    public function ajouter(array $admin, array $champs, Request $requete): void
    {
        $this->verifier($champs, null);
        $commune = (int) $admin['commune_id'] ?: Quartier::premiereCommune();
        $id = Quartier::inserer($commune, $champs);
        $this->audit->enregistrer(
            'quartier.creer',
            'quartiers',
            $id,
            apres: $champs,
            utilisateurId: (int) $admin['id'],
            requete: $requete
        );
    }

    public function modifier(int $id, array $champs, Request $requete): void
    {
        $avant = Quartier::parId($id) ?? throw HttpException::introuvable();
        $this->verifier($champs, $id);
        Quartier::modifier($id, $champs);
        $this->audit->enregistrer(
            'quartier.modifier',
            'quartiers',
            $id,
            array_intersect_key($avant, $champs),
            $champs,
            (int) $requete->utilisateur['id'],
            $requete
        );
    }

    /**
     * Contours d'un fichier GeoJSON, rapproches par la propriete « nom ». Tout ou rien.
     *
     * @return string compte rendu affiche a l'administrateur
     */
    public function importer(string $fichier, Request $requete): string
    {
        $refus = static fn (string $m): HttpException => HttpException::validation(['contours' => $m]);

        if (!is_file($fichier) || filesize($fichier) > self::OCTETS_MAX) {
            throw $refus('Le fichier ne doit pas dépasser 2 Mo.');
        }
        $geojson = json_decode((string) file_get_contents($fichier), true, 64);
        $entites = is_array($geojson) && ($geojson['type'] ?? '') === 'FeatureCollection'
            ? ($geojson['features'] ?? null)
            : null;
        if (!is_array($entites) || $entites === []) {
            throw $refus('Fichier illisible : un « FeatureCollection » GeoJSON est attendu.');
        }

        $connus = array_column(Quartier::tous(), null, 'nom');
        $contours = [];
        $inconnus = [];
        foreach ($entites as $entite) {
            $nom = $entite['properties']['nom'] ?? null;
            if (!is_string($nom) || !isset($connus[$nom])) {
                $inconnus[] = is_string($nom) ? mb_substr($nom, 0, 40) : '(sans nom)';
                continue;
            }
            $geometrie = $entite['geometry'] ?? null;
            if (!$this->estPolygone($geometrie)) {
                throw $refus("$nom : un polygone en longitude, latitude est attendu.");
            }
            $contour = ['type' => $geometrie['type'], 'coordinates' => $geometrie['coordinates']];
            // Le centre doit tomber dans le contour : detecte des coordonnees inversees.
            $q = $connus[$nom];
            $essai = [['contour_geojson' => json_encode($contour)] + $q];
            if ($this->quartiers->trouver((float) $q['centre_lat'], (float) $q['centre_lng'], $essai) === null) {
                throw $refus("$nom : le centre du quartier est hors du contour (longitude et latitude inversées ?).");
            }
            $contours[$nom] = $contour;
        }
        if ($contours === []) {
            throw $refus('Aucun polygone ne porte le nom d\'un quartier connu.');
        }

        Database::transaction(function () use ($contours, $connus, $requete): void {
            foreach ($contours as $nom => $contour) {
                $id = (int) $connus[$nom]['id'];
                Quartier::definirContour($id, json_encode($contour, JSON_THROW_ON_ERROR));
                $this->audit->enregistrer(
                    'quartier.contour',
                    'quartiers',
                    $id,
                    ['contour' => $connus[$nom]['contour_geojson'] !== null],
                    ['contour' => true],
                    (int) $requete->utilisateur['id'],
                    $requete
                );
            }
        });

        return count($contours) . ' contour(s) importé(s).'
            . ($inconnus === [] ? '' : ' Noms inconnus ignorés : ' . implode(', ', array_slice($inconnus, 0, 10)) . '.');
    }

    private function estPolygone(mixed $geometrie): bool
    {
        $polygones = match (is_array($geometrie) ? ($geometrie['type'] ?? '') : '') {
            'Polygon' => [$geometrie['coordinates'] ?? null],
            'MultiPolygon' => $geometrie['coordinates'] ?? null,
            default => null,
        };
        if (!is_array($polygones) || $polygones === []) {
            return false;
        }
        foreach ($polygones as $anneaux) {
            if (!is_array($anneaux) || $anneaux === []) {
                return false;
            }
            foreach ($anneaux as $anneau) {
                if (!is_array($anneau) || count($anneau) < 4) {
                    return false;
                }
                foreach ($anneau as $point) {
                    if (!is_array($point) || !isset($point[0], $point[1])
                        || !(is_int($point[0]) || is_float($point[0])) || !(is_int($point[1]) || is_float($point[1]))
                        || abs($point[0]) > 180 || abs($point[1]) > 90
                    ) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    private function verifier(array $champs, ?int $id): void
    {
        $erreurs = Validator::verifier($champs, [
            'nom' => 'requis|max:80',
            'centre_lat' => 'requis|nombre|entre:-90,90',
            'centre_lng' => 'requis|nombre|entre:-180,180',
        ]);
        if (!isset($erreurs['nom']) && Quartier::nomPris($champs['nom'], $id)) {
            $erreurs['nom'] = 'Un quartier porte déjà ce nom.';
        }
        if ($erreurs !== []) {
            $libelles = ['nom' => 'Nom', 'centre_lat' => 'Latitude', 'centre_lng' => 'Longitude'];
            foreach ($erreurs as $champ => $message) {
                $erreurs[$champ] = $libelles[$champ] . ' : ' . $message;
            }
            throw HttpException::validation($erreurs);
        }
    }
}
