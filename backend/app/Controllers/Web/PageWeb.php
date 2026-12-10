<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Signalement;
use App\Services\SignalementService;

/** Base des ecrans du back-office : menu, compteur « en attente » et message apres redirection. */
abstract class PageWeb
{
    protected function page(Request $requete, string $vue, array $donnees, int $statut = 200): Response
    {
        $flash = Session::get('flash');
        Session::oublier('flash');

        return Response::html(View::rendre($vue, $donnees + [
            'utilisateur' => $requete->utilisateur,
            'enAttente' => Signalement::compterParStatut([], $this->commune($requete))['en_attente'] ?? 0,
            'flash' => $flash,
            'sousTitre' => null,
            'carte' => false,
        ], 'layouts/app'), $statut);
    }

    protected function commune(Request $requete): ?int
    {
        return (new SignalementService())->commune($requete->utilisateur);
    }

    protected function revenir(string $chemin, string $message): Response
    {
        Session::set('flash', $message);

        return Response::redirection($chemin);
    }
}
