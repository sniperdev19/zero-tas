<?php

declare(strict_types=1);

namespace App\Core;

final class Env
{
    public static function get(string $cle, string $defaut = ''): string
    {
        return isset($_ENV[$cle]) ? (string) $_ENV[$cle] : $defaut;
    }

    public static function production(): bool
    {
        return self::get('APP_ENV', 'production') === 'production';
    }

    /** Jamais de details d'erreur en production, meme si APP_DEBUG est oublie a true. */
    public static function debug(): bool
    {
        return !self::production() && self::get('APP_DEBUG') === 'true';
    }
}
