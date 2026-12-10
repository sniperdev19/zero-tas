<?php

declare(strict_types=1);

namespace App\Services;

final class CsvService
{
    /** @param list<array<string, mixed>> $lignes les cles de la premiere ligne donnent les en-tetes */
    public static function ecrire(array $lignes): string
    {
        $flux = fopen('php://temp', 'w+');
        fwrite($flux, "\xEF\xBB\xBF");
        if ($lignes !== []) {
            fputcsv($flux, array_keys($lignes[0]), ';', '"', '');
        }
        foreach ($lignes as $ligne) {
            fputcsv($flux, array_map(self::cellule(...), array_values($ligne)), ';', '"', '');
        }
        rewind($flux);
        $contenu = (string) stream_get_contents($flux);
        fclose($flux);

        return $contenu;
    }

    /** Une saisie d'habitant ne doit pas devenir une formule dans un tableur. */
    private static function cellule(mixed $valeur): string
    {
        $texte = (string) $valeur;
        // Les nombres negatifs (longitude) restent des nombres.
        if ($texte !== '' && str_contains("=+-@\t\r", $texte[0]) && !is_numeric($texte)) {
            return "'" . $texte;
        }

        return $texte;
    }
}
