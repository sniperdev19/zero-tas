<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

/** Accueil provisoire : le tableau de bord (web/02) arrive en phase 3. */
final class DashboardController
{
    public function index(Request $requete): Response
    {
        return Response::html(View::rendre('dashboard/index', [
            'titre' => 'Tableau de bord',
            'utilisateur' => $requete->utilisateur,
        ], 'layouts/app'));
    }
}
