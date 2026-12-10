<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Audit
{
    public static function inserer(array $ligne): void
    {
        Database::requete(
            'INSERT INTO journal_audit
                (utilisateur_id, action, entite, entite_id, ancienne_valeur, nouvelle_valeur, ip, user_agent, cree_le)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $ligne['utilisateur_id'], $ligne['action'], $ligne['entite'], $ligne['entite_id'],
                $ligne['ancienne_valeur'], $ligne['nouvelle_valeur'], $ligne['ip'], $ligne['user_agent'],
                gmdate('Y-m-d H:i:s'),
            ]
        );
    }
}
