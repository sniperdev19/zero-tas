<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Models\Audit;

final class AuditService
{
    public function enregistrer(
        string $action,
        string $entite,
        int|string|null $entiteId = null,
        ?array $avant = null,
        ?array $apres = null,
        ?int $utilisateurId = null,
        ?Request $requete = null
    ): void {
        $json = static fn (?array $v): ?string => $v === null
            ? null
            : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        Audit::inserer([
            'utilisateur_id' => $utilisateurId,
            'action' => $action,
            'entite' => $entite,
            'entite_id' => $entiteId === null ? null : (string) $entiteId,
            'ancienne_valeur' => $json($avant),
            'nouvelle_valeur' => $json($apres),
            'ip' => $requete?->ip,
            'user_agent' => $requete === null ? null : mb_substr(mb_scrub($requete->entete('user-agent')), 0, 255),
        ]);
    }
}
