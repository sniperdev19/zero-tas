<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\Equipe;
use App\Models\Photo;
use App\Models\Referentiel;
use App\Models\Signalement;
use App\Models\Tournee;
use App\Models\Utilisateur;

/**
 * Tournees : preparation par le superviseur, execution par l'agent.
 * Invariant : un signalement « assigné » appartient a une tournee planifiee ou en cours, et a une seule.
 */
final class TourneeService
{
    private const PARAMETRES = [
        'priorite_points_par_jour', 'priorite_plafond_jours', 'priorite_points_confirmation',
        'priorite_plafond_confirmations', 'priorite_bonus_taille',
    ];

    public function __construct(
        private readonly ItineraireService $itineraire = new ItineraireService(),
        private readonly SignalementService $signalements = new SignalementService(),
        private readonly PrioriteService $priorite = new PrioriteService(),
        private readonly PhotoService $photos = new PhotoService(),
        private readonly NotificationService $notifications = new NotificationService(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    /** @return array{libelle: string, lat: float, lng: float} */
    public function depot(): array
    {
        $p = Referentiel::parametres(['depot_libelle', 'depot_lat', 'depot_lng']);

        return ['libelle' => $p['depot_libelle'], 'lat' => (float) $p['depot_lat'], 'lng' => (float) $p['depot_lng']];
    }

    /** Signalements a proposer, scores recalcules au jour (le cron de nuit arrive en phase 5). */
    public function candidats(int $equipeId): array
    {
        $parametres = Referentiel::parametres(self::PARAMETRES);

        return $this->priorite->trier(array_map(
            fn (array $s): array => ['score_priorite' => $this->priorite->calculer($s, $parametres)] + $s,
            Equipe::aRamasser($equipeId)
        ));
    }

    /**
     * Ordre optimise et distance estimee. Les signalements sont fournis par le serveur, jamais par le navigateur.
     *
     * @param array<int, array> $signalements identifiant => ligne
     * @return array{ordre: list<int>, km: float, km_voisin: float}
     */
    public function itineraire(array $signalements): array
    {
        $depot = $this->depot();
        $depart = [$depot['lat'], $depot['lng']];
        $points = array_map(
            static fn (array $s): array => [(float) $s['latitude'], (float) $s['longitude']],
            $signalements
        );
        $ordre = $this->itineraire->optimiser($depart, $points);
        $km = fn (array $route): float => $this->itineraire->estimationKm(
            $this->itineraire->longueur($depart, $route, $points)
        );

        return [
            'ordre' => $ordre,
            'km' => $km($ordre),
            'km_voisin' => $km($this->itineraire->plusProcheVoisin($depart, $points)),
        ];
    }

    /**
     * Controle les signalements choisis pour une equipe.
     *
     * @param list<int> $ids
     * @return array<int, array> identifiant => signalement
     */
    public function retenus(array $equipe, array $ids): array
    {
        if ($ids === []) {
            throw HttpException::validation(['signalements' => 'Cochez au moins un signalement.']);
        }
        if (count($ids) > (int) $equipe['capacite_signalements']) {
            throw HttpException::validation([
                'signalements' => "L'équipe est limitée à {$equipe['capacite_signalements']} étapes.",
            ]);
        }
        $disponibles = array_column($this->candidats((int) $equipe['id']), null, 'id');
        $retenus = [];
        foreach ($ids as $id) {
            $retenus[$id] = $disponibles[$id] ?? throw HttpException::validation([
                'signalements' => 'Un signalement choisi n\'est plus disponible pour cette équipe.',
            ]);
        }

        return $retenus;
    }

    /**
     * Cree la tournee (brouillon), puis la planifie si demande ; tout ou rien.
     *
     * @param list<int> $ids
     */
    public function creer(
        array $superviseur,
        int $equipeId,
        string $date,
        array $ids,
        bool $planifier,
        Request $requete
    ): int {
        $creation = function () use ($superviseur, $equipeId, $date, $ids, $planifier, $requete): int {
            $equipe = $this->equipeActive($superviseur, $equipeId);
            $this->verifierDate($date);
            $trajet = $this->itineraire($this->retenus($equipe, $ids));
            $depot = $this->depot();
            $annee = (int) gmdate('Y');
            $reference = sprintf('TRN-%d-%04d', $annee, Tournee::dernierNumero($annee) + 1);

            $id = Tournee::inserer([
                'reference' => $reference,
                'equipe_id' => $equipeId,
                'date_prevue' => $date,
                'depart_lat' => $depot['lat'],
                'depart_lng' => $depot['lng'],
                'distance_km' => $trajet['km'],
                'cree_par' => (int) $superviseur['id'],
            ]);
            foreach ($trajet['ordre'] as $i => $signalement) {
                Tournee::ajouterEtape($id, $signalement, $i + 1);
            }
            $this->audit->enregistrer(
                'tournee.creer',
                'tournees',
                $id,
                apres: ['reference' => $reference, 'equipe_id' => $equipeId, 'etapes' => count($trajet['ordre'])],
                utilisateurId: (int) $superviseur['id'],
                requete: $requete
            );
            if ($planifier) {
                $this->planifier($superviseur, $id, $requete);
            }

            return $id;
        };

        for ($essai = 1; ; $essai++) {
            try {
                return Database::transaction($creation);
            } catch (\PDOException $e) {
                // Deux creations simultanees (interblocage ou reference prise) : on rejoue une fois.
                if ($essai > 1 || !in_array($e->errorInfo[1] ?? 0, [1062, 1213], true)) {
                    throw $e;
                }
            }
        }
    }

    public function planifier(array $superviseur, int $id, Request $requete): void
    {
        Database::transaction(function () use ($superviseur, $id, $requete): void {
            $auteur = (int) $superviseur['id'];
            // Verrou sur l'equipe : deux planifications simultanees passent l'une apres l'autre.
            $equipe = (int) $this->dansPortee($superviseur, $id)['equipe_id'];
            $this->equipeActive($superviseur, $equipe);
            $t = $this->dansPortee($superviseur, $id, true);
            if ($t['statut'] !== 'brouillon') {
                throw HttpException::regleMetier('Seul un brouillon peut être planifié.');
            }
            $this->verifierDate($t['date_prevue']);
            $autre = Tournee::activeDeLEquipe($equipe, $t['date_prevue']);
            if ($autre !== null) {
                throw HttpException::regleMetier("L'équipe a déjà une tournée ce jour-là : {$autre['reference']}.");
            }
            $etapes = Tournee::etapes($id);
            if (count($etapes) > (int) $t['capacite_signalements']) {
                throw HttpException::regleMetier("L'équipe est limitée à {$t['capacite_signalements']} étapes.");
            }

            $jour = gmdate('d/m', strtotime($t['date_prevue']));
            foreach ($etapes as $etape) {
                $s = Signalement::parId((int) $etape['id'], true);
                if ($s['statut'] !== 'valide') {
                    throw HttpException::regleMetier(
                        "{$s['reference']} n'est plus disponible : déjà dans une autre tournée ou déjà traité."
                    );
                }
                $this->signalements->changerStatut($s, 'assigne', $auteur, "Tournée {$t['reference']}");
                $this->notifications->notifier(
                    [$s['habitant_id']],
                    (int) $s['id'],
                    'Ramassage prévu',
                    "Ton signalement {$s['reference']} est prévu dans la tournée du $jour."
                );
            }
            Tournee::changerStatut($id, 'planifiee');
            $this->audit->enregistrer(
                'tournee.planifier',
                'tournees',
                $id,
                ['statut' => 'brouillon'],
                ['statut' => 'planifiee', 'signalements' => array_map('intval', array_column($etapes, 'id'))],
                $auteur,
                $requete
            );
            $this->notifications->notifier(
                $this->agentsActifs($equipe),
                null,
                'Tournée planifiée',
                "Tournée {$t['reference']} le $jour : " . count($etapes) . ' étape(s).'
            );
        });
    }

    public function annuler(array $superviseur, int $id, Request $requete): void
    {
        Database::transaction(function () use ($superviseur, $id, $requete): void {
            $auteur = (int) $superviseur['id'];
            $t = $this->dansPortee($superviseur, $id, true);
            if (!in_array($t['statut'], ['brouillon', 'planifiee', 'en_cours'], true)) {
                throw HttpException::regleMetier('Cette tournée ne peut plus être annulée.');
            }
            if ($t['statut'] !== 'brouillon') {
                $this->libererRestants($id, $auteur, "Tournée {$t['reference']} annulée");
                $this->notifications->notifier(
                    $this->agentsActifs((int) $t['equipe_id']),
                    null,
                    'Tournée annulée',
                    "La tournée {$t['reference']} est annulée."
                );
            }
            Tournee::changerStatut($id, 'annulee');
            $this->audit->enregistrer(
                'tournee.annuler',
                'tournees',
                $id,
                ['statut' => $t['statut']],
                ['statut' => 'annulee'],
                $auteur,
                $requete
            );
        });
    }

    // --- Agent ---

    public function demarrer(array $agent, int $id, Request $requete): void
    {
        Database::transaction(function () use ($agent, $id, $requete): void {
            $t = $this->deLAgent($agent, $id);
            if (in_array($t['statut'], ['en_cours', 'terminee'], true)) {
                return; // Renvoi par la file hors connexion.
            }
            if ($t['statut'] !== 'planifiee') {
                throw HttpException::regleMetier('Cette tournée ne peut pas être démarrée.');
            }
            if ($t['date_prevue'] !== gmdate('Y-m-d')) {
                throw HttpException::regleMetier('Cette tournée n\'est pas prévue aujourd\'hui.');
            }
            Tournee::changerStatut($id, 'en_cours');
            $this->audit->enregistrer(
                'tournee.demarrer',
                'tournees',
                $id,
                ['statut' => 'planifiee'],
                ['statut' => 'en_cours'],
                (int) $agent['id'],
                $requete
            );
        });
    }

    /** « Ramassé » : la photo apres est obligatoire (memoire.md §6). */
    public function marquerFait(array $agent, int $etapeId, ?string $photo, string $remarque, Request $requete): void
    {
        $remarque = mb_scrub(trim($remarque));
        if (mb_strlen($remarque) > 255) {
            throw HttpException::validation(['remarque' => '255 caractères maximum.']);
        }
        if ($this->etapeDeLAgent($agent, $etapeId)['statut'] === 'fait') {
            return; // Reponse perdue puis renvoyee : deja enregistre.
        }
        if ($photo === null) {
            throw HttpException::validation(['photo' => 'La photo après ramassage est obligatoire.']);
        }

        $fichier = $this->photos->enregistrer($photo);
        $utilisee = false;
        try {
            Database::transaction(function () use ($agent, $etapeId, $fichier, $remarque, $requete, &$utilisee): void {
                $s = $this->verrouillerEtape($etapeId, 'fait');
                if ($s === null) {
                    return;
                }
                $auteur = (int) $agent['id'];
                Photo::inserer((int) $s['id'], 'apres', $fichier, $auteur);
                Tournee::traiterEtape($etapeId, 'fait', null);
                $this->signalements->changerStatut($s, 'ramasse', $auteur, $remarque === '' ? null : $remarque, [
                    'ramasse_par' => $auteur,
                    'ramasse_le' => gmdate('Y-m-d H:i:s'),
                ]);
                $this->audit->enregistrer(
                    'signalement.ramasser',
                    'signalements',
                    (int) $s['id'],
                    ['statut' => 'assigne'],
                    ['statut' => 'ramasse', 'etape_id' => $etapeId],
                    $auteur,
                    $requete
                );
                $this->notifications->notifier(
                    array_unique([(int) $s['habitant_id'], ...Signalement::confirmateurs((int) $s['id'])]),
                    (int) $s['id'],
                    'Tas ramassé',
                    "Ton signalement {$s['reference']} a été ramassé. Merci !"
                );
                $utilisee = true;
            });
        } catch (\Throwable $e) {
            $utilisee = false;
            throw $e;
        } finally {
            // Photo non rattachee (refus ou doublon d'envoi) : on ne garde pas de fichier orphelin.
            if (!$utilisee) {
                $this->photos->supprimer($fichier['chemin']);
            }
        }
    }

    public function marquerImpossible(array $agent, int $etapeId, string $motif, Request $requete): void
    {
        $motif = mb_scrub(trim($motif));
        if ($motif === '' || mb_strlen($motif) > 255) {
            throw HttpException::validation([
                'motif' => $motif === '' ? 'Le motif est obligatoire.' : '255 caractères maximum.',
            ]);
        }
        if ($this->etapeDeLAgent($agent, $etapeId)['statut'] === 'impossible') {
            return;
        }
        Database::transaction(function () use ($agent, $etapeId, $motif, $requete): void {
            $s = $this->verrouillerEtape($etapeId, 'impossible');
            if ($s === null) {
                return;
            }
            $auteur = (int) $agent['id'];
            Tournee::traiterEtape($etapeId, 'impossible', $motif);
            $this->signalements->changerStatut($s, 'impossible', $auteur, $motif, ['motif_rejet' => $motif]);
            $this->audit->enregistrer(
                'signalement.impossible',
                'signalements',
                (int) $s['id'],
                ['statut' => 'assigne'],
                ['statut' => 'impossible', 'etape_id' => $etapeId, 'motif' => $motif],
                $auteur,
                $requete
            );
            $this->notifications->notifier([$s['habitant_id']], (int) $s['id'], 'Ramassage reporté', "{$s['reference']} : $motif");
            $tournee = Tournee::parId((int) Tournee::etape($etapeId)['tournee_id']);
            $this->notifications->notifier(
                Utilisateur::superviseurs((int) $tournee['commune_id']),
                (int) $s['id'],
                'Ramassage impossible',
                "{$s['reference']} : $motif"
            );
        });
    }

    /** Les etapes non traitees rendent leur signalement « validé » : il sera replanifie. */
    public function terminer(array $agent, int $id, Request $requete): void
    {
        Database::transaction(function () use ($agent, $id, $requete): void {
            $t = $this->deLAgent($agent, $id);
            if ($t['statut'] === 'terminee') {
                return;
            }
            if ($t['statut'] !== 'en_cours') {
                throw HttpException::regleMetier('Cette tournée n\'est pas en cours.');
            }
            $restants = $this->libererRestants($id, (int) $agent['id'], "Non traité dans la tournée {$t['reference']}");
            Tournee::changerStatut($id, 'terminee');
            $this->audit->enregistrer(
                'tournee.terminer',
                'tournees',
                $id,
                ['statut' => 'en_cours'],
                ['statut' => 'terminee', 'etapes_non_traitees' => $restants],
                (int) $agent['id'],
                $requete
            );
        });
    }

    // --- Outils ---

    private function dansPortee(array $superviseur, int $id, bool $verrouiller = false): array
    {
        return Tournee::parId($id, $this->signalements->commune($superviseur), $verrouiller)
            ?? throw HttpException::introuvable();
    }

    /** Un agent ne voit que les tournees de son equipe, brouillons exclus. */
    private function deLAgent(array $agent, int $id): array
    {
        $t = Tournee::parId($id, null, true);
        if ($t === null || (int) $t['equipe_id'] !== (int) $agent['equipe_id'] || $t['statut'] === 'brouillon') {
            throw HttpException::introuvable();
        }

        return $t;
    }

    private function etapeDeLAgent(array $agent, int $etapeId): array
    {
        return Tournee::etapeDeLEquipe($etapeId, (int) $agent['equipe_id']) ?? throw HttpException::introuvable();
    }

    /**
     * Verrouille tournee, etape et signalement avant de traiter l'etape.
     * Retourne null si elle est deja dans l'etat voulu.
     */
    private function verrouillerEtape(int $etapeId, string $voulu): ?array
    {
        $tournee = Tournee::parId((int) Tournee::etape($etapeId)['tournee_id'], null, true);
        $etape = Tournee::etape($etapeId, true);
        if ($etape['statut'] === $voulu) {
            return null;
        }
        if ($tournee['statut'] !== 'en_cours') {
            throw HttpException::regleMetier('La tournée n\'est pas en cours.');
        }
        if ($etape['statut'] !== 'a_faire') {
            throw HttpException::regleMetier('Cette étape a déjà été traitée.');
        }

        return Signalement::parId((int) $etape['signalement_id'], true);
    }

    private function libererRestants(int $tourneeId, int $auteur, string $commentaire): int
    {
        $liberes = 0;
        foreach (Tournee::etapes($tourneeId) as $etape) {
            if ($etape['etape_statut'] !== 'a_faire') {
                continue;
            }
            $s = Signalement::parId((int) $etape['id'], true);
            if ($s['statut'] === 'assigne') {
                $this->signalements->changerStatut($s, 'valide', $auteur, $commentaire);
                $liberes++;
            }
        }

        return $liberes;
    }

    private function equipeActive(array $superviseur, int $equipeId): array
    {
        $equipe = Equipe::parId($equipeId, $this->signalements->commune($superviseur), true);
        if ($equipe === null || !$equipe['actif']) {
            throw HttpException::validation(['equipe_id' => 'Choisissez une équipe.']);
        }

        return $equipe;
    }

    private function verifierDate(string $date): void
    {
        $lue = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($lue === false || $lue->format('Y-m-d') !== $date || $date < gmdate('Y-m-d')) {
            throw HttpException::validation(['date_prevue' => 'La date doit être aujourd\'hui ou plus tard.']);
        }
    }

    /** @return list<int> */
    private function agentsActifs(int $equipeId): array
    {
        return array_values(array_map(
            static fn (array $a): int => (int) $a['id'],
            array_filter(Equipe::agents($equipeId), static fn (array $a): bool => $a['statut'] === 'actif')
        ));
    }
}
