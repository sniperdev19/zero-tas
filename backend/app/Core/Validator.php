<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Regles : requis, email, telephone, chiffres:N, entier, nombre, entre:min,max,
 * min:N, max:N (longueur en caracteres), dans:a,b,c.
 */
final class Validator
{
    /** @return array<string, string> champ => message d'erreur (vide si tout est valide) */
    public static function verifier(array $donnees, array $regles): array
    {
        $erreurs = [];

        foreach ($regles as $champ => $liste) {
            $liste = explode('|', $liste);
            $valeur = $donnees[$champ] ?? null;

            if ($valeur !== null && !is_scalar($valeur)) {
                $erreurs[$champ] = 'Valeur invalide.';
                continue;
            }
            $valeur = trim((string) $valeur);

            if ($valeur === '') {
                if (in_array('requis', $liste, true)) {
                    $erreurs[$champ] = 'Ce champ est obligatoire.';
                }
                continue;
            }

            foreach ($liste as $regle) {
                [$nom, $argument] = array_pad(explode(':', $regle, 2), 2, '');
                $message = self::appliquer($nom, $argument, $valeur);
                if ($message !== null) {
                    $erreurs[$champ] = $message;
                    break;
                }
            }
        }

        return $erreurs;
    }

    private static function appliquer(string $regle, string $argument, string $v): ?string
    {
        switch ($regle) {
            case 'requis':
                return null;
            case 'email':
                return filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Adresse email invalide.';
            case 'telephone':
                return preg_match('/^\+225\d{10}$/D', $v) ? null : 'Numéro de téléphone invalide.';
            case 'chiffres':
                return preg_match('/^\d{' . (int) $argument . '}$/D', $v) ? null : "Saisissez $argument chiffres.";
            case 'entier':
                return filter_var($v, FILTER_VALIDATE_INT) !== false ? null : 'Nombre entier attendu.';
            case 'nombre':
                return is_numeric($v) ? null : 'Nombre attendu.';
            case 'entre':
                [$min, $max] = explode(',', $argument);

                return is_numeric($v) && $v >= (float) $min && $v <= (float) $max
                    ? null : "Valeur attendue entre $min et $max.";
            case 'min':
                return mb_strlen($v) >= (int) $argument ? null : "$argument caractères minimum.";
            case 'max':
                return mb_strlen($v) <= (int) $argument ? null : "$argument caractères maximum.";
            case 'dans':
                return in_array($v, explode(',', $argument), true) ? null : 'Valeur non autorisée.';
            default:
                throw new \InvalidArgumentException("Règle de validation inconnue : $regle");
        }
    }
}
