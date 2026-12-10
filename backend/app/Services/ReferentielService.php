<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Referentiel;

final class ReferentielService
{
    /** Seuls les parametres utiles a l'application mobile sont exposes. */
    private const PARAMETRES_PUBLICS = [
        'rayon_doublon_m', 'max_signalements_jour', 'photo_taille_max_ko', 'otp_duree_minutes',
    ];

    public function pourApplication(): array
    {
        return [
            'types_dechets' => array_map(static fn (array $t): array => [
                'id' => (int) $t['id'],
                'code' => $t['code'],
                'libelle' => $t['libelle'],
                'couleur_hex' => $t['couleur_hex'],
            ], Referentiel::typesDechets()),
            'quartiers' => array_map(static fn (array $q): array => [
                'id' => (int) $q['id'],
                'nom' => $q['nom'],
                'centre_lat' => (float) $q['centre_lat'],
                'centre_lng' => (float) $q['centre_lng'],
            ], Referentiel::quartiers()),
            'parametres' => array_map('intval', Referentiel::parametres(self::PARAMETRES_PUBLICS)),
        ];
    }
}
