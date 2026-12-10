<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\ReferentielService;

final class ReferentielController
{
    public function index(Request $requete): Response
    {
        return Response::succes((new ReferentielService())->pourApplication());
    }
}
