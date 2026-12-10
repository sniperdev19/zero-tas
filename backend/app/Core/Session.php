<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    private const INACTIVITE_MAX = 1800;

    public static function demarrer(): void
    {
        if (PHP_SAPI === 'cli') {
            $_SESSION ??= [];

            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $dossier = BASE_PATH . '/storage/cache/sessions';
        if (!is_dir($dossier)) {
            mkdir($dossier, 0750, true);
        }
        session_save_path($dossier);
        session_name('zerotas');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            // En local (http) un cookie Secure ne serait jamais renvoye.
            'secure' => Env::production() || (($_SERVER['HTTPS'] ?? 'off') !== 'off'),
            'samesite' => 'Lax',
        ]);
        $options = ['use_strict_mode' => 1, 'gc_maxlifetime' => self::INACTIVITE_MAX];
        session_start($options);

        if (isset($_SESSION['vu_le']) && time() - $_SESSION['vu_le'] > self::INACTIVITE_MAX) {
            self::detruire();
            session_start($options);
            session_regenerate_id(true);
        }
        $_SESSION['vu_le'] = time();
    }

    public static function get(string $cle): mixed
    {
        return $_SESSION[$cle] ?? null;
    }

    public static function set(string $cle, mixed $valeur): void
    {
        $_SESSION[$cle] = $valeur;
    }

    public static function oublier(string $cle): void
    {
        unset($_SESSION[$cle]);
    }

    public static function regenerer(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        // Nouveau niveau de privilege : nouveau jeton CSRF.
        unset($_SESSION['csrf']);
    }

    public static function detruire(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
