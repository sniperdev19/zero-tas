<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\Request;
use App\Models\Notification;
use App\Models\Quartier;
use App\Models\Signalement;
use App\Models\Utilisateur;

final class ProfilService
{
    /** Liste blanche : la ligne utilisateur contient le mot de passe hache. */
    public function voir(int $id): array
    {
        $u = Utilisateur::parId($id);

        return [
            'id' => $id,
            'role' => $u['role'],
            'nom' => $u['nom'],
            'prenoms' => $u['prenoms'],
            'telephone' => $u['telephone'],
            'changement_requis' => (bool) $u['doit_changer_mot_de_passe'],
            'quartier_id' => $u['quartier_id'] === null ? null : (int) $u['quartier_id'],
            'notifications_non_lues' => Notification::nonLues($id),
            'totaux' => Signalement::totauxHabitant($id),
        ];
    }

    public function modifier(int $id, array $champs, Request $requete): array
    {
        if (isset($champs['quartier_id']) && !Quartier::estActif((int) $champs['quartier_id'])) {
            throw HttpException::validation(['quartier_id' => 'Quartier inconnu.']);
        }
        if ($champs !== []) {
            $avant = array_intersect_key(Utilisateur::parId($id), $champs);
            Utilisateur::modifierProfil($id, $champs);
            (new AuditService())->enregistrer(
                'utilisateur.modifier',
                'utilisateurs',
                $id,
                $avant,
                $champs,
                $id,
                $requete
            );
        }

        return $this->voir($id);
    }
}
