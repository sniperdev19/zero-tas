<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Appareil;
use App\Models\Notification;

final class NotificationController
{
    public function index(Request $requete): Response
    {
        return Response::succes(array_map(static fn (array $n): array => [
            'id' => (int) $n['id'],
            'signalement_id' => $n['signalement_id'] === null ? null : (int) $n['signalement_id'],
            'titre' => $n['titre'],
            'message' => $n['message'],
            'lu' => $n['lu_le'] !== null,
            'cree_le' => str_replace(' ', 'T', $n['cree_le']) . 'Z',
        ], Notification::pour((int) $requete->utilisateur['id'])));
    }

    public function lire(Request $requete): Response
    {
        if (!Notification::lire((int) $requete->utilisateur['id'], (int) $requete->params['id'])) {
            throw HttpException::introuvable();
        }

        return Response::succes(null);
    }

    public function toutLire(Request $requete): Response
    {
        Notification::lire((int) $requete->utilisateur['id']);

        return Response::succes(null);
    }

    public function enregistrerAppareil(Request $requete): Response
    {
        $jeton = $requete->champ('jeton_push');
        $plateforme = $requete->champ('plateforme');
        if (!preg_match('/^Expo(nent)?PushToken\[[A-Za-z0-9_\-]{10,200}\]$/D', $jeton)
            || !in_array($plateforme, ['android', 'ios'], true)
        ) {
            throw HttpException::validation(['jeton_push' => 'Jeton ou plateforme invalide.']);
        }
        Appareil::enregistrer((int) $requete->utilisateur['id'], $jeton, $plateforme);

        return Response::succes(null);
    }
}
