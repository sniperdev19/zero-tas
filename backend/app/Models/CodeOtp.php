<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class CodeOtp
{
    /** Nombre de codes envoyes depuis une heure, par numero ou par IP. */
    public static function envoisRecents(string $colonne, string $valeur): int
    {
        // Liste blanche : le nom de colonne n'est jamais libre.
        $colonne = $colonne === 'ip' ? 'ip' : 'telephone';

        return (int) Database::requete(
            "SELECT COUNT(*) FROM codes_otp WHERE $colonne = ? AND cree_le > ?",
            [$valeur, gmdate('Y-m-d H:i:s', time() - 3600)]
        )->fetchColumn();
    }

    public static function creer(string $telephone, string $hache, int $minutes, string $ip): void
    {
        Database::requete(
            'INSERT INTO codes_otp (telephone, code_hash, expire_le, ip, cree_le) VALUES (?, ?, ?, ?, ?)',
            [$telephone, $hache, gmdate('Y-m-d H:i:s', time() + $minutes * 60), $ip, gmdate('Y-m-d H:i:s')]
        );
    }

    /** Seul le dernier code envoye est accepte. */
    public static function dernier(string $telephone): ?array
    {
        return Database::requete(
            "SELECT * FROM codes_otp WHERE telephone = ? AND objet = 'connexion' ORDER BY id DESC LIMIT 1",
            [$telephone]
        )->fetch() ?: null;
    }

    /** Reserve un essai ; faux si le code est utilise, expire ou epuise. */
    public static function consommerEssai(int $id, int $max): bool
    {
        return Database::requete(
            'UPDATE codes_otp SET essais = essais + 1
             WHERE id = ? AND essais < ? AND utilise_le IS NULL AND expire_le > ?',
            [$id, $max, gmdate('Y-m-d H:i:s')]
        )->rowCount() === 1;
    }

    public static function marquerUtilise(int $id): bool
    {
        return Database::requete(
            'UPDATE codes_otp SET utilise_le = ? WHERE id = ? AND utilise_le IS NULL',
            [gmdate('Y-m-d H:i:s'), $id]
        )->rowCount() === 1;
    }
}
