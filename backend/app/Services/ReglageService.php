<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\Reglage;

/** Seuls les parametres listes ici sont modifiables, chacun dans des bornes sures. */
final class ReglageService
{
    /** cle => [libelle, unite, minimum, maximum] (entiers) */
    public const NOMBRES = [
        'rayon_doublon_m' => ['Rayon de détection des doublons', 'mètres', 5, 500],
        'fenetre_doublon_jours' => ['Fenêtre de comparaison des doublons', 'jours', 1, 90],
        'max_signalements_jour' => ['Signalements maximum par habitant', 'par jour', 1, 100],
        'seuil_suspension_rejets' => ['Suspension automatique après', 'rejets', 1, 100],
        'priorite_points_par_jour' => ["Points de priorité par jour d'ancienneté", 'points', 0, 100],
        'priorite_plafond_jours' => ['Ancienneté maximale prise en compte', 'jours', 1, 90],
        'priorite_points_confirmation' => ['Points par confirmation', 'points', 0, 100],
        'priorite_plafond_confirmations' => ['Confirmations prises en compte', 'au plus', 0, 50],
        'otp_duree_minutes' => ["Durée de validité d'un code SMS", 'minutes', 1, 10],
        'otp_max_par_heure' => ['Codes SMS par numéro', 'par heure', 1, 10],
        'retention_photos_mois' => ['Conservation des photos après ramassage', 'mois', 1, 60],
    ];

    /** cle => [libelle, minimum, maximum] (coordonnees du depot) */
    public const COORDONNEES = [
        'depot_lat' => ['Latitude du dépôt', -90, 90],
        'depot_lng' => ['Longitude du dépôt', -180, 180],
    ];

    public const TAILLES = ['petit', 'moyen', 'gros'];

    public function __construct(private readonly AuditService $audit = new AuditService())
    {
    }

    /** Enregistre tout le formulaire ; seules les valeurs changees sont ecrites et journalisees. */
    public function enregistrer(array $admin, array $saisie, Request $requete): int
    {
        $valeurs = $this->controler($saisie);

        return Database::transaction(function () use ($admin, $valeurs, $requete): int {
            $actuelles = Reglage::tous(true);
            $changes = 0;
            foreach ($valeurs as $cle => $valeur) {
                if (!isset($actuelles[$cle]) || $actuelles[$cle] === $valeur) {
                    continue;
                }
                Reglage::modifier($cle, $valeur);
                $this->audit->enregistrer(
                    'parametre.modifier',
                    'parametres',
                    $cle,
                    ['valeur' => $actuelles[$cle]],
                    ['valeur' => $valeur],
                    (int) $admin['id'],
                    $requete
                );
                $changes++;
            }

            return $changes;
        });
    }

    public function ajouterType(array $admin, array $saisie, Request $requete): void
    {
        $c = $this->controlerType($saisie);
        $c['code'] = trim((string) ($saisie['code'] ?? ''));
        if (!preg_match('/^[a-z0-9_]{2,30}$/D', $c['code'])) {
            throw HttpException::validation(['code' => 'Code : 2 à 30 minuscules, chiffres ou « _ ».']);
        }

        Database::transaction(function () use ($admin, $c, $requete): void {
            if (Reglage::codePris($c['code'])) {
                throw HttpException::validation(['code' => 'Ce code existe déjà.']);
            }
            $id = Reglage::ajouterType($c);
            $this->audit->enregistrer('type_dechet.creer', 'types_dechets', $id, null, $c, (int) $admin['id'], $requete);
        });
    }

    public function modifierType(array $admin, int $id, array $saisie, Request $requete): void
    {
        $c = $this->controlerType($saisie);

        Database::transaction(function () use ($admin, $id, $c, $requete): void {
            $type = Reglage::type($id) ?? throw HttpException::introuvable();
            if (!$c['actif'] && Reglage::typesActifs($id) === 0) {
                throw HttpException::regleMetier('Au moins un type de déchets doit rester actif.');
            }
            $avant = [
                'libelle' => $type['libelle'],
                'poids_priorite' => (int) $type['poids_priorite'],
                'couleur_hex' => $type['couleur_hex'],
                'actif' => (int) $type['actif'],
            ];
            if ($avant === $c) {
                return;
            }
            Reglage::modifierType($id, $c);
            $this->audit->enregistrer('type_dechet.modifier', 'types_dechets', $id, $avant, $c, (int) $admin['id'], $requete);
        });
    }

    /** @return array<string, string> valeurs normalisees, pretes a stocker */
    private function controler(array $saisie): array
    {
        $valeurs = [];
        $erreurs = [];
        $entier = static function (mixed $v, int $min, int $max): ?int {
            $n = filter_var(is_string($v) ? trim($v) : $v, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

            return $n === false ? null : $n;
        };

        foreach (self::NOMBRES as $cle => [$libelle, , $min, $max]) {
            $n = $entier($saisie[$cle] ?? null, $min, $max);
            if ($n === null) {
                $erreurs[$cle] = "$libelle : entre $min et $max.";
                continue;
            }
            $valeurs[$cle] = (string) $n;
        }

        foreach (self::COORDONNEES as $cle => [$libelle, $min, $max]) {
            $v = str_replace(',', '.', trim(is_string($saisie[$cle] ?? null) ? $saisie[$cle] : ''));
            if (!preg_match('/^-?\d{1,3}(\.\d{1,8})?$/D', $v) || (float) $v < $min || (float) $v > $max) {
                $erreurs[$cle] = "$libelle : nombre entre $min et $max.";
                continue;
            }
            $valeurs[$cle] = $v;
        }

        $depot = mb_scrub(trim(is_string($saisie['depot_libelle'] ?? null) ? $saisie['depot_libelle'] : ''));
        if ($depot === '' || mb_strlen($depot) > 120) {
            $erreurs['depot_libelle'] = 'Nom du dépôt : 1 à 120 caractères.';
        } else {
            $valeurs['depot_libelle'] = $depot;
        }

        $bonus = [];
        foreach (self::TAILLES as $taille) {
            $n = $entier($saisie["bonus_$taille"] ?? null, 0, 100);
            if ($n === null) {
                $erreurs["bonus_$taille"] = "Bonus « $taille » : entre 0 et 100.";
                continue;
            }
            $bonus[$taille] = $n;
        }
        if (count($bonus) === count(self::TAILLES)) {
            $valeurs['priorite_bonus_taille'] = json_encode($bonus, JSON_THROW_ON_ERROR);
        }

        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return $valeurs;
    }

    private function controlerType(array $saisie): array
    {
        $libelle = mb_scrub(trim((string) ($saisie['libelle'] ?? '')));
        $couleur = strtoupper(trim((string) ($saisie['couleur_hex'] ?? '')));
        $poids = filter_var($saisie['poids_priorite'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
        $erreurs = [];
        if ($libelle === '' || mb_strlen($libelle) > 60) {
            $erreurs['libelle'] = 'Libellé : 1 à 60 caractères.';
        }
        if (!preg_match('/^#[0-9A-F]{6}$/D', $couleur)) {
            $erreurs['couleur_hex'] = 'Couleur attendue au format #RRGGBB.';
        }
        if ($poids === false) {
            $erreurs['poids_priorite'] = 'Poids : entre 0 et 100.';
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return ['libelle' => $libelle, 'poids_priorite' => $poids, 'couleur_hex' => $couleur, 'actif' => empty($saisie['actif']) ? 0 : 1];
    }
}
