<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function jeton(): string
    {
        if (!is_string(Session::get('csrf'))) {
            Session::set('csrf', bin2hex(random_bytes(32)));
        }

        return Session::get('csrf');
    }

    public static function valide(string $recu): bool
    {
        $attendu = Session::get('csrf');

        return is_string($attendu) && $recu !== '' && hash_equals($attendu, $recu);
    }

    public static function champ(): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::jeton() . '">';
    }
}
