<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\SignalementService;

final class SignalementController
{
    private const POSITION = [
        'latitude' => 'requis|nombre|entre:-90,90',
        'longitude' => 'requis|nombre|entre:-180,180',
    ];

    public function verifierDoublon(Request $requete): Response
    {
        $this->valider($requete->post, self::POSITION);

        return Response::succes((new SignalementService())->doublons(
            $requete->utilisateur,
            (float) $requete->champ('latitude'),
            (float) $requete->champ('longitude')
        ));
    }

    public function creer(Request $requete): Response
    {
        if ($requete->champ('_envoi_trop_gros') !== '') {
            throw HttpException::validation(['photo' => 'La photo ne doit pas dépasser 5 Mo.']);
        }
        $erreurs = Validator::verifier($requete->post, self::POSITION + [
            'type_dechet_id' => 'requis|entier',
            'taille' => 'requis|dans:petit,moyen,gros',
            'precision_m' => 'entier|entre:0,65535',
            'repere' => 'max:150',
            'commentaire' => 'max:500',
        ]);
        $photo = $requete->fichier('photo');
        if ($photo === null) {
            $erreurs['photo'] = 'La photo est obligatoire.';
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        $champs = [];
        foreach (['latitude', 'longitude', 'type_dechet_id', 'taille', 'precision_m', 'repere', 'commentaire'] as $c) {
            $valeur = mb_scrub(trim($requete->champ($c)));
            $champs[$c] = $valeur === '' ? null : $valeur;
        }

        return Response::succes(
            (new SignalementService())->creer($requete->utilisateur, $champs, $photo, $requete),
            201
        );
    }

    public function miens(Request $requete): Response
    {
        $page = filter_var(
            $requete->query['page'] ?? 1,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 100000]]
        );

        return Response::succes((new SignalementService())->miens($requete->utilisateur, $page ?: 1));
    }

    public function proches(Request $requete): Response
    {
        $position = ['latitude' => $requete->query['lat'] ?? '', 'longitude' => $requete->query['lng'] ?? ''];
        $this->valider($position, self::POSITION);

        return Response::succes((new SignalementService())->proches(
            $requete->utilisateur,
            (float) $position['latitude'],
            (float) $position['longitude']
        ));
    }

    public function voir(Request $requete): Response
    {
        return Response::succes(
            (new SignalementService())->detail($requete->utilisateur, (int) $requete->params['id'])
        );
    }

    public function photo(Request $requete): Response
    {
        $type = ($requete->query['type'] ?? 'avant') === 'apres' ? 'apres' : 'avant';

        return Response::image(
            (new SignalementService())->photo($requete->utilisateur, (int) $requete->params['id'], $type)
        );
    }

    public function confirmer(Request $requete): Response
    {
        return Response::succes(
            (new SignalementService())->confirmer($requete->utilisateur, (int) $requete->params['id'], $requete)
        );
    }

    private function valider(array $donnees, array $regles): void
    {
        $erreurs = Validator::verifier($donnees, $regles);
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }
    }
}
