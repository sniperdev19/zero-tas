<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    /** Sous-dossier d'installation (vide a la racine d'un domaine). */
    public static string $base = '';

    public static function rendre(string $vue, array $donnees = [], ?string $layout = null): string
    {
        $contenu = self::inclure($vue, $donnees);

        return $layout === null ? $contenu : self::inclure($layout, $donnees + ['contenu' => $contenu]);
    }

    /** Echappement obligatoire de toute donnee affichee. */
    public static function e(mixed $valeur): string
    {
        return htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function url(string $chemin): string
    {
        return self::e(self::$base . $chemin);
    }

    private static function inclure(string $__vue, array $__donnees): string
    {
        extract($__donnees, EXTR_SKIP);
        ob_start();
        try {
            require BASE_PATH . '/app/Views/' . $__vue . '.php';
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
