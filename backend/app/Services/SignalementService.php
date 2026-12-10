<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\Appareil;
use App\Models\JetonApi;
use App\Models\Photo;
use App\Models\Referentiel;
use App\Models\Signalement;
use App\Models\Utilisateur;

final class SignalementService
{
    private const RAYON_PROCHES_M = 500;
    /** Transitions autorisees (architecture.md §6). */
    private const TRANSITIONS = [
        'en_attente' => ['valide', 'rejete', 'doublon'],
        'valide' => ['assigne'],
        'assigne' => ['ramasse', 'impossible', 'valide'],
        'impossible' => ['valide'],
    ];
    private const PARAMETRES_PRIORITE = [
        'priorite_points_par_jour', 'priorite_plafond_jours', 'priorite_points_confirmation',
        'priorite_plafond_confirmations', 'priorite_bonus_taille',
    ];

    public function __construct(
        private readonly PhotoService $photos = new PhotoService(),
        private readonly PrioriteService $priorite = new PrioriteService(),
        private readonly NotificationService $notifications = new NotificationService(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    /** Les champs sont deja valides par le controleur. */
    public function creer(array $habitant, array $champs, string $photo, Request $requete): array
    {
        $type = Referentiel::typeDechet((int) $champs['type_dechet_id'])
            ?? throw HttpException::validation(['type_dechet_id' => 'Type de déchets inconnu.']);
        $max = (int) Referentiel::parametres(['max_signalements_jour'])['max_signalements_jour'];
        // Premier controle pour ne pas traiter une photo inutile ; recontrole sous verrou.
        $this->verifierLimite((int) $habitant['id'], $max);

        $fichier = $this->photos->enregistrer($photo);
        for ($essai = 1; ; $essai++) {
            try {
                return $this->inserer($habitant, $champs, $type, $fichier, $max, $requete);
            } catch (\Throwable $e) {
                // Deux creations simultanees (interblocage ou reference prise) : on rejoue une fois.
                $conflit = $e instanceof \PDOException && in_array($e->errorInfo[1] ?? 0, [1062, 1213], true);
                if ($conflit && $essai === 1) {
                    continue;
                }
                $this->photos->supprimer($fichier['chemin']);
                throw $e;
            }
        }
    }

    public function confirmer(array $habitant, int $id, Request $requete): array
    {
        return Database::transaction(function () use ($habitant, $id, $requete): array {
            $habitantId = (int) $habitant['id'];
            $s = Signalement::parId($id, true);
            // Rejete ou doublon : on ne revele rien.
            if ($s === null || in_array($s['statut'], ['rejete', 'doublon'], true)) {
                throw HttpException::introuvable();
            }
            if (!in_array($s['statut'], Signalement::OUVERTS, true)) {
                throw HttpException::regleMetier('Ce tas n\'est plus à confirmer.');
            }
            if ((int) $s['habitant_id'] === $habitantId) {
                throw HttpException::regleMetier('Tu ne peux pas confirmer ton propre signalement.');
            }
            if (Signalement::aConfirme($id, $habitantId)) {
                throw HttpException::regleMetier('Tu as déjà confirmé ce tas.');
            }

            Signalement::ajouterConfirmation($id, $habitantId);
            $nombre = (int) $s['nb_confirmations'] + 1;
            $score = $this->priorite->calculer(
                ['nb_confirmations' => $nombre] + $s,
                Referentiel::parametres(self::PARAMETRES_PRIORITE)
            );
            Signalement::definirScore($id, $score);

            $this->audit->enregistrer(
                'signalement.confirmer',
                'signalements',
                $id,
                apres: ['nb_confirmations' => $nombre, 'score_priorite' => $score],
                utilisateurId: $habitantId,
                requete: $requete
            );
            // Sans le nom du voisin (securite.md §2).
            $this->notifications->notifier(
                [$s['habitant_id']],
                $id,
                'Un voisin confirme',
                "Un voisin a confirmé que le tas {$s['reference']} est toujours là."
            );

            return ['nb_confirmations' => $nombre];
        });
    }

    public function valider(array $superviseur, int $id, Request $requete): void
    {
        $this->decider($superviseur, $id, 'valide', null, null, $requete);
    }

    public function rejeter(array $superviseur, int $id, string $motif, Request $requete): void
    {
        $motif = mb_scrub(trim($motif));
        if ($motif === '' || mb_strlen($motif) > 255) {
            throw HttpException::validation([
                'motif' => $motif === '' ? 'Le motif est obligatoire pour un rejet.' : '255 caractères maximum.',
            ]);
        }
        $this->decider($superviseur, $id, 'rejete', $motif, null, $requete);
    }

    public function marquerDoublon(array $superviseur, int $id, string $reference, Request $requete): void
    {
        $origine = Signalement::parReference(strtoupper(trim($reference)), $this->commune($superviseur));
        if ($origine === null || (int) $origine['id'] === $id || in_array($origine['statut'], ['rejete', 'doublon'], true)) {
            throw HttpException::validation([
                'reference' => 'Indiquez la référence d\'un autre signalement, ni rejeté ni doublon.',
            ]);
        }
        $this->decider($superviseur, $id, 'doublon', null, $origine, $requete);
    }

    /** Commune de la portee : null pour l'admin, qui voit tout. */
    public function commune(array $utilisateur): ?int
    {
        return $utilisateur['role'] === 'admin' ? null : (int) $utilisateur['commune_id'];
    }

    /** Seul point d'entree des decisions : uniquement depuis « en attente ». */
    private function decider(
        array $superviseur,
        int $id,
        string $statut,
        ?string $motif,
        ?array $origine,
        Request $requete
    ): void {
        Database::transaction(function () use ($superviseur, $id, $statut, $motif, $origine, $requete): void {
            $auteur = (int) $superviseur['id'];
            $s = Signalement::dansPortee($id, $this->commune($superviseur), true)
                ?? throw HttpException::introuvable();
            if ($s['statut'] !== 'en_attente') {
                throw HttpException::regleMetier('Ce signalement a déjà été traité.');
            }

            $doublonDe = $origine === null ? null : (int) $origine['id'];
            $this->changerStatut(
                $s,
                $statut,
                $auteur,
                $origine === null ? $motif : "Rattaché à {$origine['reference']}",
                [
                    'valide_par' => $auteur,
                    'valide_le' => gmdate('Y-m-d H:i:s'),
                    'motif_rejet' => $motif,
                    'doublon_de_id' => $doublonDe,
                ]
            );

            $apres = ['statut' => $statut];
            if ($motif !== null) {
                $apres['motif_rejet'] = $motif;
            }
            if ($doublonDe !== null) {
                $apres['doublon_de_id'] = $doublonDe;
            }
            if ($statut === 'valide') {
                $score = $this->priorite->calculer($s, Referentiel::parametres(self::PARAMETRES_PRIORITE));
                Signalement::definirScore($id, $score);
                $apres['score_priorite'] = $score;
            }
            $this->audit->enregistrer(
                'signalement.' . ['valide' => 'valider', 'rejete' => 'rejeter', 'doublon' => 'doublon'][$statut],
                'signalements',
                $id,
                ['statut' => 'en_attente'],
                $apres,
                $auteur,
                $requete
            );

            [$titre, $message] = match ($statut) {
                'valide' => ['Signalement validé', "Ton signalement {$s['reference']} est validé. Il passera dans une tournée."],
                'rejete' => ['Signalement non retenu', "{$s['reference']} : $motif"],
                'doublon' => ['Déjà signalé', "{$s['reference']} : ce tas était déjà signalé ({$origine['reference']})."],
            };
            $this->notifications->notifier([$s['habitant_id']], $id, $titre, $message);

            if ($statut === 'rejete') {
                $this->compterRejet((int) $s['habitant_id'], $auteur, $requete);
            }
        });
    }

    /**
     * Seul point d'entree d'un changement de statut : transition controlee et historique.
     * A appeler dans une transaction, avec le signalement lu sous verrou ; l'appelant journalise et notifie.
     */
    public function changerStatut(
        array $signalement,
        string $statut,
        int $auteur,
        ?string $commentaire = null,
        array $colonnes = []
    ): void {
        if (!in_array($statut, self::TRANSITIONS[$signalement['statut']] ?? [], true)) {
            throw HttpException::regleMetier("Le signalement {$signalement['reference']} a déjà changé de statut.");
        }
        $id = (int) $signalement['id'];
        Signalement::modifierStatut($id, $statut, $colonnes);
        Signalement::historiser($id, $signalement['statut'], $statut, $auteur, $commentaire);
    }

    /** Un tas reporte par un agent repasse « validé » pour etre replanifie. */
    public function revalider(array $superviseur, int $id, Request $requete): void
    {
        Database::transaction(function () use ($superviseur, $id, $requete): void {
            $auteur = (int) $superviseur['id'];
            $s = Signalement::dansPortee($id, $this->commune($superviseur), true)
                ?? throw HttpException::introuvable();
            if ($s['statut'] !== 'impossible') {
                throw HttpException::regleMetier('Seul un signalement reporté peut être remis en « validé ».');
            }
            $this->changerStatut($s, 'valide', $auteur, 'Remis à planifier', ['motif_rejet' => null]);
            $score = $this->priorite->calculer($s, Referentiel::parametres(self::PARAMETRES_PRIORITE));
            Signalement::definirScore($id, $score);
            $this->audit->enregistrer(
                'signalement.revalider',
                'signalements',
                $id,
                ['statut' => 'impossible'],
                ['statut' => 'valide', 'score_priorite' => $score],
                $auteur,
                $requete
            );
            $this->notifications->notifier(
                [$s['habitant_id']],
                $id,
                'Ramassage à replanifier',
                "Ton signalement {$s['reference']} sera replanifié."
            );
        });
    }

    /** Anti-abus (securite.md §3) : suspension au seuil de rejets. */
    private function compterRejet(int $habitantId, int $auteur, Request $requete): void
    {
        $total = Utilisateur::ajouterRejet($habitantId);
        $seuil = (int) Referentiel::parametres(['seuil_suspension_rejets'])['seuil_suspension_rejets'];
        if ($total < $seuil || !Utilisateur::suspendre($habitantId)) {
            return;
        }
        JetonApi::revoquerTous($habitantId);
        Appareil::desactiverTous($habitantId);
        $this->audit->enregistrer(
            'utilisateur.suspendre',
            'utilisateurs',
            $habitantId,
            ['statut' => 'actif'],
            ['statut' => 'suspendu', 'nb_signalements_rejetes' => $total],
            $auteur,
            $requete
        );
        $this->notifications->notifier(
            Utilisateur::admins(),
            null,
            'Compte suspendu',
            "Un compte habitant (n° $habitantId) a atteint $total signalements rejetés."
        );
    }

    /** Detail reserve a l'auteur : tout autre compte recoit 404. */
    public function detail(array $habitant, int $id): array
    {
        $s = Signalement::parId($id);
        if ($s === null || (int) $s['habitant_id'] !== (int) $habitant['id']) {
            throw HttpException::introuvable();
        }
        $tournee = $s['statut'] === 'assigne' ? Signalement::tourneeActive($id) : null;

        return $this->resume($s) + [
            'repere' => $s['repere'],
            'commentaire' => $s['commentaire'],
            'motif' => in_array($s['statut'], ['rejete', 'impossible'], true) ? $s['motif_rejet'] : null,
            'nb_confirmations' => (int) $s['nb_confirmations'],
            'photos' => Photo::types($id),
            'tournee' => $tournee,
            'historique' => array_map(fn (array $h): array => [
                'statut' => $h['nouveau_statut'],
                'commentaire' => $h['commentaire'],
                'le' => $this->iso($h['cree_le']),
            ], Signalement::historique($id)),
        ];
    }

    public function miens(array $habitant, int $page, int $parPage = 20): array
    {
        $totaux = Signalement::totauxHabitant((int) $habitant['id']);

        return [
            'signalements' => array_map(
                $this->resume(...),
                Signalement::deHabitant((int) $habitant['id'], $parPage, ($page - 1) * $parPage)
            ),
            'page' => $page,
            'pages' => max(1, (int) ceil($totaux['total'] / $parPage)),
            'totaux' => $totaux,
        ];
    }

    /** Tas ouverts autour de l'habitant : aucune donnee sur les auteurs. */
    public function proches(array $habitant, float $lat, float $lng): array
    {
        return array_map(
            fn (array $s): array => $this->public($s, (int) $habitant['id']),
            array_slice(Signalement::ouvertsAutour($lat, $lng, self::RAYON_PROCHES_M), 0, 50)
        );
    }

    public function doublons(array $habitant, float $lat, float $lng): array
    {
        $quartier = (new QuartierService())->trouver($lat, $lng);

        return [
            'quartier' => $quartier === null ? null : ['id' => (int) $quartier['id'], 'nom' => $quartier['nom']],
            'doublons' => array_map(
                fn (array $s): array => $this->public($s, (int) $habitant['id']),
                (new DoublonService())->chercher($lat, $lng)
            ),
        ];
    }

    /** Photo : la sienne, ou la photo avant d'un tas ouvert deja modere. */
    public function photo(array $habitant, int $id, string $type): string
    {
        $s = Signalement::parId($id);
        $autorise = $s !== null && (
            (int) $s['habitant_id'] === (int) $habitant['id']
            || ($type === 'avant' && in_array($s['statut'], ['valide', 'assigne'], true))
        );
        $photo = $autorise ? Photo::dernier($id, $type) : null;

        return ($photo === null ? null : $this->photos->lire($photo['chemin'])) ?? throw HttpException::introuvable();
    }

    private function verifierLimite(int $habitantId, int $max): void
    {
        // Dates en UTC, qui est aussi l'heure d'Abidjan.
        if (Signalement::nombreDepuis($habitantId, gmdate('Y-m-d 00:00:00')) >= $max) {
            throw HttpException::regleMetier("Limite atteinte : $max signalements par jour.");
        }
    }

    private function inserer(array $habitant, array $c, array $type, array $fichier, int $max, Request $requete): array
    {
        return Database::transaction(function () use ($habitant, $c, $type, $fichier, $max, $requete): array {
            $habitantId = (int) $habitant['id'];
            Utilisateur::verrouiller($habitantId);
            $this->verifierLimite($habitantId, $max);

            $lat = round((float) $c['latitude'], 6);
            $lng = round((float) $c['longitude'], 6);
            $quartier = (new QuartierService())->trouver($lat, $lng);
            $annee = (int) gmdate('Y');
            $reference = sprintf('SIG-%d-%05d', $annee, Signalement::dernierNumero($annee) + 1);
            $creeLe = gmdate('Y-m-d H:i:s');

            $id = Signalement::inserer([
                'reference' => $reference,
                'habitant_id' => $habitantId,
                'quartier_id' => $quartier['id'] ?? null,
                'type_dechet_id' => $type['id'],
                'latitude' => $lat,
                'longitude' => $lng,
                'precision_m' => $c['precision_m'],
                'repere' => $c['repere'],
                'commentaire' => $c['commentaire'],
                'taille' => $c['taille'],
                'score_priorite' => $this->priorite->calculer(
                    [
                        'cree_le' => $creeLe,
                        'nb_confirmations' => 0,
                        'poids_priorite' => $type['poids_priorite'],
                        'taille' => $c['taille'],
                    ],
                    Referentiel::parametres(self::PARAMETRES_PRIORITE)
                ),
                'cree_le' => $creeLe,
            ]);
            Photo::inserer($id, 'avant', $fichier, $habitantId);
            Signalement::historiser($id, null, 'en_attente', $habitantId);
            $this->audit->enregistrer(
                'signalement.creer',
                'signalements',
                $id,
                apres: ['reference' => $reference, 'statut' => 'en_attente'],
                utilisateurId: $habitantId,
                requete: $requete
            );
            $this->notifications->notifier(
                Utilisateur::superviseurs(isset($quartier['commune_id']) ? (int) $quartier['commune_id'] : null),
                $id,
                'Nouveau signalement',
                'Nouveau signalement ' . ($quartier === null ? 'hors zone' : 'à ' . $quartier['nom']) . " ($reference)."
            );

            $this->notifications->notifier(
                [$habitantId],
                $id,
                'Signalement envoyé',
                "$reference est en cours de vérification."
            );

            return $this->resume(Signalement::parId($id));
        });
    }

    private function resume(array $s): array
    {
        return [
            'id' => (int) $s['id'],
            'reference' => $s['reference'],
            'statut' => $s['statut'],
            'type' => $s['type_libelle'],
            'couleur_hex' => $s['couleur_hex'],
            'taille' => $s['taille'],
            'quartier' => $s['quartier'],
            'latitude' => (float) $s['latitude'],
            'longitude' => (float) $s['longitude'],
            'cree_le' => $this->iso($s['cree_le']),
        ];
    }

    private function public(array $s, int $habitantId): array
    {
        $mien = (int) $s['habitant_id'] === $habitantId;

        return $this->resume($s) + [
            'distance_m' => (int) round($s['distance_m']),
            'a_photo' => $mien || in_array($s['statut'], ['valide', 'assigne'], true),
            'est_le_mien' => $mien,
            'deja_confirme' => Signalement::aConfirme((int) $s['id'], $habitantId),
        ];
    }

    private function iso(string $date): string
    {
        return str_replace(' ', 'T', $date) . 'Z';
    }
}
