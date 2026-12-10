<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\Annuaire;
use App\Models\Appareil;
use App\Models\Equipe;
use App\Models\JetonApi;
use App\Models\Utilisateur;

/** Comptes geres par l'administrateur (securite.md §2 et §4). */
final class UtilisateurService
{
    /** Les habitants s'inscrivent eux-memes ; les agents sont crees depuis les equipes. */
    public const ROLES_CREABLES = ['superviseur' => 'Superviseur propreté', 'admin' => 'Administrateur'];

    public function __construct(
        private readonly AuthService $auth = new AuthService(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    public function creer(array $admin, array $champs, Request $requete): int
    {
        $role = (string) ($champs['role'] ?? '');
        if (!isset(self::ROLES_CREABLES[$role])) {
            throw HttpException::validation(['role' => 'Choisissez un rôle.']);
        }
        $c = $this->controler($role, $champs);
        $hache = $this->hacher((string) ($champs['mot_de_passe'] ?? ''));

        return Database::transaction(function () use ($admin, $role, $c, $hache, $requete): int {
            $this->unicite($c);
            $id = Annuaire::creer($role, $c, $hache);
            $this->journaliser($admin, 'utilisateur.creer', $id, null, ['role' => $role, 'commune_id' => $c['commune_id']], $requete);

            return $id;
        });
    }

    public function modifier(array $admin, int $id, array $champs, Request $requete): void
    {
        $u = $this->compte($id);
        if ($u['role'] === 'habitant') {
            // Le numero est l'identifiant de connexion d'un habitant : l'admin ne le change pas.
            throw HttpException::regleMetier('Les habitants modifient eux-mêmes leur profil.');
        }
        $c = $this->controler($u['role'], $champs);

        Database::transaction(function () use ($admin, $u, $id, $c, $requete): void {
            $this->unicite($c, $id);
            $avant = array_intersect_key($u, $c);
            Annuaire::modifier($id, $c);
            $this->journaliser($admin, 'utilisateur.modifier', $id, $avant, $c, $requete);
        });
    }

    public function changerStatut(array $admin, int $id, string $statut, Request $requete): void
    {
        if (!in_array($statut, ['actif', 'suspendu'], true)) {
            throw HttpException::validation(['statut' => 'Statut inconnu.']);
        }
        if ($id === (int) $admin['id']) {
            throw HttpException::regleMetier('Vous ne pouvez pas modifier le statut de votre propre compte.');
        }

        Database::transaction(function () use ($admin, $id, $statut, $requete): void {
            $admins = Annuaire::adminsActifsVerrouilles();
            $u = $this->compte($id);
            if ($u['statut'] === $statut) {
                return;
            }
            if ($statut === 'suspendu') {
                if ($u['role'] === 'admin' && $admins <= 1) {
                    throw HttpException::regleMetier('Il doit rester au moins un administrateur actif.');
                }
                Utilisateur::definirStatut($id, 'suspendu');
                JetonApi::revoquerTous($id);
                Appareil::desactiverTous($id);
            } else {
                Annuaire::reactiver($id);
            }
            $this->journaliser(
                $admin,
                'utilisateur.statut',
                $id,
                ['statut' => $u['statut'], 'rejets' => (int) $u['nb_signalements_rejetes']],
                ['statut' => $statut],
                $requete
            );
        });
    }

    /** Mot de passe provisoire : il devra etre change a la prochaine connexion. */
    public function definirMotDePasse(array $admin, int $id, string $motDePasse, Request $requete): void
    {
        if ($id === (int) $admin['id']) {
            throw HttpException::regleMetier('Changez votre mot de passe depuis « Mot de passe ».');
        }
        $u = $this->compte($id);
        if ($u['role'] === 'habitant') {
            throw HttpException::regleMetier('Les habitants se connectent par code SMS.');
        }
        $hache = $this->hacher($motDePasse);

        Database::transaction(function () use ($admin, $id, $hache, $requete): void {
            Utilisateur::definirMotDePasse($id, $hache, true);
            JetonApi::revoquerTous($id);
            Appareil::desactiverTous($id);
            $this->journaliser($admin, 'utilisateur.mot_de_passe', $id, null, null, $requete);
        });
    }

    public function compte(int $id): array
    {
        $u = Utilisateur::parId($id);
        if ($u === null || $u['statut'] === 'supprime') {
            throw HttpException::introuvable();
        }

        return $u;
    }

    private function controler(string $role, array $champs): array
    {
        $texte = static fn (string $cle): string => mb_scrub(trim((string) ($champs[$cle] ?? '')));
        $nom = $texte('nom');
        $prenoms = $texte('prenoms');
        $email = mb_strtolower($texte('email'));
        $telephone = AuthService::normaliserTelephone($texte('telephone'));
        $commune = null;
        $erreurs = [];

        if ($nom === '' || mb_strlen($nom) > 80) {
            $erreurs['nom'] = 'Le nom est obligatoire (80 caractères maximum).';
        }
        if ($prenoms === '' || mb_strlen($prenoms) > 120) {
            $erreurs['prenoms'] = 'Les prénoms sont obligatoires (120 caractères maximum).';
        }
        if (!preg_match('/^\+225\d{10}$/D', $telephone)) {
            $erreurs['telephone'] = 'Numéro attendu : 10 chiffres.';
        }
        // L'email sert de connexion au back-office ; les agents se connectent par telephone.
        if ($role === 'agent') {
            $email = null;
        } elseif (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs['email'] = 'Email invalide.';
        }
        if ($role === 'superviseur') {
            $commune = (int) ($champs['commune_id'] ?? 0);
            if (!in_array($commune, array_map('intval', array_column(Equipe::communes(), 'id')), true)) {
                $erreurs['commune_id'] = 'Choisissez la commune gérée.';
            }
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return ['nom' => $nom, 'prenoms' => $prenoms, 'telephone' => $telephone, 'email' => $email, 'commune_id' => $commune];
    }

    private function unicite(array $c, int $sauf = 0): void
    {
        if (Annuaire::telephonePris($c['telephone'], $sauf)) {
            throw HttpException::validation(['telephone' => 'Ce numéro est déjà utilisé par un compte.']);
        }
        if ($c['email'] !== null && Annuaire::emailPris($c['email'], $sauf)) {
            throw HttpException::validation(['email' => 'Cet email est déjà utilisé par un compte.']);
        }
    }

    private function hacher(string $motDePasse): string
    {
        try {
            return $this->auth->hacherMotDePasse($motDePasse);
        } catch (HttpException $e) {
            throw HttpException::validation(['mot_de_passe' => $e->getMessage()]);
        }
    }

    private function journaliser(array $admin, string $action, int $id, ?array $avant, ?array $apres, Request $requete): void
    {
        $this->audit->enregistrer($action, 'utilisateurs', $id, $avant, $apres, (int) $admin['id'], $requete);
    }
}
