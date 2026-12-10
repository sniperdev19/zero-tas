<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Annuaire;
use App\Models\Equipe;
use App\Services\UtilisateurService;

final class UtilisateurController extends PageWeb
{
    private const PAR_PAGE = 25;

    public function index(Request $requete): Response
    {
        return $this->ecran($requete);
    }

    public function creer(Request $requete): Response
    {
        return $this->agir($requete, function (UtilisateurService $s) use ($requete): string {
            $s->creer($requete->utilisateur, $requete->post, $requete);

            return 'Compte créé. Il devra changer son mot de passe à la première connexion.';
        });
    }

    public function modifier(Request $requete): Response
    {
        return $this->agir($requete, function (UtilisateurService $s) use ($requete): string {
            $s->modifier($requete->utilisateur, (int) $requete->params['id'], $requete->post, $requete);

            return 'Compte modifié.';
        });
    }

    public function statut(Request $requete): Response
    {
        return $this->agir($requete, function (UtilisateurService $s) use ($requete): string {
            $statut = $requete->champ('statut');
            $s->changerStatut($requete->utilisateur, (int) $requete->params['id'], $statut, $requete);

            return $statut === 'actif' ? 'Compte réactivé.' : 'Compte suspendu : ses sessions sont fermées.';
        });
    }

    public function motDePasse(Request $requete): Response
    {
        return $this->agir($requete, function (UtilisateurService $s) use ($requete): string {
            $s->definirMotDePasse($requete->utilisateur, (int) $requete->params['id'], $requete->champ('mot_de_passe'), $requete);

            return 'Mot de passe provisoire défini.';
        });
    }

    private function agir(Request $requete, \Closure $action): Response
    {
        try {
            $message = $action(new UtilisateurService());
        } catch (HttpException $e) {
            if (!in_array($e->statut, [409, 422], true)) {
                throw $e;
            }

            return $this->ecran($requete, $e->champs !== [] ? implode(' ', $e->champs) : $e->getMessage(), $e->statut);
        }

        return $this->revenir('/utilisateurs', $message);
    }

    private function ecran(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $texte = static fn (string $cle): string => is_string($requete->query[$cle] ?? null) ? $requete->query[$cle] : '';
        $onglet = isset(Annuaire::ONGLETS[$texte('onglet')]) ? $texte('onglet') : 'tous';
        $recherche = mb_substr(mb_scrub(trim($texte('nom'))), 0, 80);
        $nombres = Annuaire::compter($recherche);
        $pages = max(1, (int) ceil($nombres[$onglet] / self::PAR_PAGE));
        $page = min($pages, max(1, (int) $texte('page')));
        $demande = (int) ($requete->params['id'] ?? $texte('modifier'));

        return $this->page($requete, 'utilisateurs/index', [
            'titre' => 'Utilisateurs',
            'menu' => 'utilisateurs',
            'onglet' => $onglet,
            'recherche' => $recherche,
            'nombres' => $nombres,
            'comptes' => Annuaire::lister($onglet, $recherche, $page, self::PAR_PAGE),
            'page' => $page,
            'pages' => $pages,
            'edition' => $demande > 0 ? (new UtilisateurService())->compte($demande) : null,
            'communes' => Equipe::communes(),
            'erreur' => $erreur,
        ], $statut);
    }
}
