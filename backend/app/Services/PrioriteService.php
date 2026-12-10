<?php

declare(strict_types=1);

namespace App\Services;

/** Score de priorite (architecture.md §5.1). Service pur. */
final class PrioriteService
{
    /**
     * @param array $s cree_le, nb_confirmations, poids_priorite, taille
     * @param array $p parametres priorite_*
     */
    public function calculer(array $s, array $p, ?\DateTimeInterface $aujourdhui = null): int
    {
        // Jours calendaires : l'heure du signalement ne compte pas.
        $creation = new \DateTimeImmutable(substr($s['cree_le'], 0, 10));
        $jour = new \DateTimeImmutable(($aujourdhui ?? new \DateTimeImmutable('today'))->format('Y-m-d'));
        $jours = max(0, (int) $creation->diff($jour)->format('%r%a'));

        $score = min($jours, (int) $p['priorite_plafond_jours']) * (int) $p['priorite_points_par_jour'];
        $score += min((int) $s['nb_confirmations'], (int) $p['priorite_plafond_confirmations'])
            * (int) $p['priorite_points_confirmation'];
        $score += (int) $s['poids_priorite'];
        $score += (int) (json_decode($p['priorite_bonus_taille'], true)[$s['taille']] ?? 0);

        return $score;
    }

    /** Score decroissant, puis le plus ancien d'abord. */
    public function trier(array $signalements): array
    {
        usort($signalements, static fn (array $a, array $b): int => [$b['score_priorite'], $a['cree_le']]
            <=> [$a['score_priorite'], $b['cree_le']]);

        return $signalements;
    }


    /**
     * Decomposition d'un score deja enregistre : l'anciennete est le reste,
     * le total affiche est donc toujours celui de la liste.
     */
    public function detailler(array $s, array $p): array
    {
        $confirmations = min((int) $s['nb_confirmations'], (int) $p['priorite_plafond_confirmations'])
            * (int) $p['priorite_points_confirmation'];
        $taille = (int) (json_decode($p['priorite_bonus_taille'], true)[$s['taille']] ?? 0);
        $type = (int) $s['poids_priorite'];

        return [
            'type' => $type,
            'taille' => $taille,
            'confirmations' => $confirmations,
            'anciennete' => max(0, (int) $s['score_priorite'] - $type - $taille - $confirmations),
        ];
    }
}
