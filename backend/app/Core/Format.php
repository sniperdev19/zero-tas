<?php

declare(strict_types=1);

namespace App\Core;

/** Mise en forme des valeurs affichees dans le back-office. Dates en UTC (heure d'Abidjan). */
final class Format
{
    public const STATUTS = [
        'en_attente' => 'En attente',
        'valide' => 'Validé',
        'assigne' => 'Assigné',
        'ramasse' => 'Ramassé',
        'rejete' => 'Rejeté',
        'doublon' => 'Doublon',
        'impossible' => 'Reporté',
    ];

    public const TAILLES = ['petit' => 'Petit', 'moyen' => 'Moyen', 'gros' => 'Gros'];

    public static function ilYA(string $date): string
    {
        $minutes = max(0, (int) floor((time() - strtotime($date . ' UTC')) / 60));

        return match (true) {
            $minutes < 1 => "à l'instant",
            $minutes < 60 => "il y a $minutes min",
            $minutes < 1440 => 'il y a ' . intdiv($minutes, 60) . ' h',
            default => 'il y a ' . intdiv($minutes, 1440) . ' j',
        };
    }

    public static function dateHeure(string $date): string
    {
        return gmdate('d/m/Y H:i', strtotime($date . ' UTC'));
    }

    public static function nom(?string $nom, ?string $prenoms): string
    {
        return trim("$nom $prenoms") ?: 'Sans nom';
    }

    /** Niveau d'affichage du score (couleur de la jauge). */
    public static function priorite(int $score): string
    {
        return match (true) {
            $score >= 70 => 'haute',
            $score >= 40 => 'moyenne',
            default => 'basse',
        };
    }

    /** Pastille de la couleur d'un type : attribut SVG, la CSP interdit les styles en ligne. */
    public static function pastille(string $couleur): string
    {
        return '<svg class="pastille" width="8" height="8" aria-hidden="true"><circle cx="4" cy="4" r="4" fill="'
            . View::e($couleur) . '"/></svg>';
    }
}
