<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Models\Entretien;
use App\Models\Referentiel;
use App\Models\Signalement;
use App\Models\Utilisateur;

/** Taches planifiees (cycle.md exemple 3). Chacune laisse une ligne au log et au journal d'audit. */
final class CronService
{
    public const TACHES = ['priorites', 'rappels', 'purge', 'push'];
    private const PARAMETRES_PRIORITE = [
        'priorite_points_par_jour', 'priorite_plafond_jours', 'priorite_points_confirmation',
        'priorite_plafond_confirmations', 'priorite_bonus_taille',
    ];
    private const DELAI_RAPPEL_HEURES = 48;

    public function __construct(
        private readonly PhotoService $photos = new PhotoService(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    /** @return array<string, int> ce qui a ete fait */
    public function executer(string $tache): array
    {
        if (!in_array($tache, self::TACHES, true)) {
            throw HttpException::validation(['tache' => 'Tâche inconnue.']);
        }
        $verrou = "zero_tas_cron_$tache";
        if (!Entretien::verrouiller($verrou)) {
            throw HttpException::regleMetier("La tâche $tache est déjà en cours.");
        }

        try {
            $bilan = $this->$tache();
        } finally {
            Entretien::liberer($verrou);
        }
        // push passe toutes les 5 minutes : sans envoi, rien au journal (ineffacable).
        if ($tache !== 'push' || $bilan['envoyes'] > 0) {
            $this->audit->enregistrer("cron.$tache", 'systeme', apres: $bilan);
        }
        Logger::ecrire('cron-' . gmdate('Y-m-d') . '.log', "$tache " . json_encode($bilan));

        return $bilan;
    }

    private function priorites(): array
    {
        $parametres = Referentiel::parametres(self::PARAMETRES_PRIORITE);
        $service = new PrioriteService();
        $modifies = 0;
        foreach (Entretien::aNoter() as $s) {
            $score = $service->calculer($s, $parametres);
            if ($score !== (int) $s['score_priorite']) {
                Signalement::definirScore((int) $s['id'], $score);
                $modifies++;
            }
        }

        return ['recalcules' => $modifies];
    }

    private function rappels(): array
    {
        $limite = gmdate('Y-m-d H:i:s', time() - self::DELAI_RAPPEL_HEURES * 3600);
        $notifications = new NotificationService();
        $total = 0;
        Database::transaction(function () use ($limite, $notifications, &$total): void {
            foreach (Entretien::enAttenteParCommune($limite) as $ligne) {
                $nombre = (int) $ligne['nombre'];
                $total += $nombre;
                $notifications->notifier(
                    Utilisateur::superviseurs($ligne['commune_id'] === null ? null : (int) $ligne['commune_id']),
                    null,
                    'Signalements en attente',
                    "$nombre signalement(s) à vérifier depuis plus de " . self::DELAI_RAPPEL_HEURES . ' h.'
                );
            }
        });

        return ['en_retard' => $total];
    }

    private function purge(): array
    {
        $hier = gmdate('Y-m-d H:i:s', time() - 86400);
        $mois = max(1, (int) Referentiel::parametres(['retention_photos_mois'])['retention_photos_mois']);
        $photos = Entretien::photosPerimees(gmdate('Y-m-d H:i:s', strtotime("-$mois months")));
        foreach ($photos as $photo) {
            // La ligne d'abord : un fichier orphelin vaut mieux qu'une photo annoncee et introuvable.
            Entretien::supprimerPhoto((int) $photo['id']);
            $this->photos->supprimer($photo['chemin']);
        }

        return [
            'codes' => Entretien::purgerCodes($hier),
            'jetons' => Entretien::purgerJetons($hier),
            'photos' => count($photos),
        ];
    }

    private function push(): array
    {
        return ['envoyes' => (new PushService())->renvoyer()];
    }
}
