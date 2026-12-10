<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Models\Journal;
use App\Services\AuditService;
use App\Services\CsvService;

final class JournalController extends PageWeb
{
    private const PAR_PAGE = 25;
    private const MAX_EXPORT = 10000;

    public function index(Request $requete): Response
    {
        $filtres = $this->filtres($requete);
        $total = Journal::compter($filtres);
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min($pages, max(1, (int) $this->texte($requete, 'page')));

        return $this->page($requete, 'journal/index', [
            'titre' => "Journal d'audit",
            'sousTitre' => 'Actions sensibles, avec ancienne et nouvelle valeur',
            'menu' => 'journal',
            'filtres' => $filtres,
            'lignes' => Journal::lister($filtres, self::PAR_PAGE, ($page - 1) * self::PAR_PAGE),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'auteurs' => Journal::auteurs(),
            'actions' => Journal::actions(),
            'entites' => Journal::entites(),
            'maxExport' => self::MAX_EXPORT,
        ]);
    }

    public function exporter(Request $requete): Response
    {
        $filtres = $this->filtres($requete);
        $lignes = array_map(static fn (array $l): array => [
            'date_utc' => $l['cree_le'],
            'auteur' => $l['utilisateur_id'] === null ? '' : trim($l['nom'] . ' ' . $l['prenoms']),
            'action' => $l['action'],
            'table' => $l['entite'],
            'element' => $l['entite_id'],
            'avant' => $l['ancienne_valeur'],
            'apres' => $l['nouvelle_valeur'],
            'ip' => $l['ip'],
        ], Journal::lister($filtres, self::MAX_EXPORT));
        (new AuditService())->enregistrer(
            'journal.exporter',
            'journal_audit',
            apres: array_filter($filtres) + ['lignes' => count($lignes)],
            utilisateurId: (int) $requete->utilisateur['id'],
            requete: $requete
        );

        return Response::csv(CsvService::ecrire($lignes), 'zerotas-journal-' . gmdate('Y-m-d') . '.csv');
    }

    private function texte(Request $requete, string $cle): string
    {
        $valeur = $requete->query[$cle] ?? '';

        return is_string($valeur) ? mb_substr(mb_scrub(trim($valeur)), 0, 60) : '';
    }

    private function filtres(Request $requete): array
    {
        $date = function (string $cle) use ($requete): string {
            $v = $this->texte($requete, $cle);
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);

            return $d !== false && $d->format('Y-m-d') === $v ? $v : '';
        };
        $auteur = $this->texte($requete, 'auteur');

        return [
            'auteur' => $auteur === 'systeme' || ctype_digit($auteur) ? $auteur : '',
            'action' => $this->texte($requete, 'action'),
            'entite' => $this->texte($requete, 'entite'),
            'du' => $date('du'),
            'au' => $date('au'),
        ];
    }
}
