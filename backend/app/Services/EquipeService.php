<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\Appareil;
use App\Models\Equipe;
use App\Models\JetonApi;
use App\Models\Utilisateur;

/** Equipes et comptes agents, dans la commune du superviseur (securite.md §1 et §4). */
final class EquipeService
{
    public function __construct(
        private readonly AuthService $auth = new AuthService(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    public function creer(array $utilisateur, array $champs, int $communeChoisie, Request $requete): int
    {
        $commune = $this->commune($utilisateur) ?? $communeChoisie;
        if (!in_array($commune, array_map('intval', array_column(Equipe::communes(), 'id')), true)) {
            throw HttpException::validation(['commune_id' => 'Choisissez une commune.']);
        }
        $c = $this->controler($commune, $champs);

        return Database::transaction(function () use ($utilisateur, $commune, $c, $requete): int {
            $id = Equipe::inserer($commune, $c);
            $this->journaliser($utilisateur, 'equipe.creer', 'equipes', $id, null, $c, $requete);

            return $id;
        });
    }

    /** @param list<int> $quartiers */
    public function modifier(array $utilisateur, int $id, array $champs, array $quartiers, Request $requete): void
    {
        Database::transaction(function () use ($utilisateur, $id, $champs, $quartiers, $requete): void {
            $equipe = $this->equipe($utilisateur, $id);
            $commune = (int) $equipe['commune_id'];
            $c = $this->controler($commune, $champs, $id) + ['actif' => empty($champs['actif']) ? 0 : 1];
            $permis = array_map('intval', array_column(Equipe::quartiersDeLaCommune($commune), 'id'));
            $quartiers = array_values(array_intersect(array_unique($quartiers), $permis));
            $avant = [
                'nom' => $equipe['nom'],
                'vehicule' => $equipe['vehicule'],
                'capacite' => (int) $equipe['capacite_signalements'],
                'actif' => (int) $equipe['actif'],
                'quartiers' => array_map('intval', array_column(Equipe::quartiers($id), 'id')),
            ];

            Equipe::modifier($id, $c);
            Equipe::definirQuartiers($id, $quartiers);
            $this->journaliser($utilisateur, 'equipe.modifier', 'equipes', $id, $avant, $c + ['quartiers' => $quartiers], $requete);
        });
    }

    public function ajouterAgent(array $utilisateur, int $equipeId, array $champs, Request $requete): void
    {
        $nom = mb_scrub(trim($champs['nom']));
        $prenoms = mb_scrub(trim($champs['prenoms']));
        $telephone = AuthService::normaliserTelephone($champs['telephone']);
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
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }
        $hache = $this->hacher($champs['mot_de_passe']);

        Database::transaction(function () use ($utilisateur, $equipeId, $nom, $prenoms, $telephone, $hache, $requete): void {
            $this->equipe($utilisateur, $equipeId);
            if (Utilisateur::parTelephone($telephone) !== null) {
                throw HttpException::validation(['telephone' => 'Ce numéro est déjà utilisé par un compte.']);
            }
            $id = Utilisateur::creerAgent($nom, $prenoms, $telephone, $equipeId, $hache);
            $this->journaliser(
                $utilisateur,
                'utilisateur.creer',
                'utilisateurs',
                $id,
                null,
                ['role' => 'agent', 'equipe_id' => $equipeId],
                $requete
            );
        });
    }

    /** Mot de passe provisoire : l'agent devra le changer, ses sessions sont fermees. */
    public function definirMotDePasse(array $utilisateur, int $agentId, string $motDePasse, Request $requete): void
    {
        $agent = $this->agent($utilisateur, $agentId);
        Utilisateur::definirMotDePasse((int) $agent['id'], $this->hacher($motDePasse), true);
        JetonApi::revoquerTous((int) $agent['id']);
        Appareil::desactiverTous((int) $agent['id']);
        $this->journaliser($utilisateur, 'utilisateur.mot_de_passe', 'utilisateurs', $agentId, null, null, $requete);
    }

    public function changerStatutAgent(array $utilisateur, int $agentId, string $statut, Request $requete): void
    {
        $agent = $this->agent($utilisateur, $agentId);
        if (!in_array($statut, ['actif', 'suspendu'], true) || $agent['statut'] === 'supprime') {
            throw HttpException::validation(['statut' => 'Statut inconnu.']);
        }
        Utilisateur::definirStatut($agentId, $statut);
        if ($statut === 'suspendu') {
            JetonApi::revoquerTous($agentId);
            Appareil::desactiverTous($agentId);
        }
        $this->journaliser(
            $utilisateur,
            'utilisateur.statut',
            'utilisateurs',
            $agentId,
            ['statut' => $agent['statut']],
            ['statut' => $statut],
            $requete
        );
    }

    private function hacher(string $motDePasse): string
    {
        try {
            return $this->auth->hacherMotDePasse($motDePasse);
        } catch (HttpException $e) {
            throw HttpException::validation(['mot_de_passe' => $e->getMessage()]);
        }
    }

    private function commune(array $utilisateur): ?int
    {
        return (new SignalementService())->commune($utilisateur);
    }

    private function equipe(array $utilisateur, int $id): array
    {
        return Equipe::parId($id, $this->commune($utilisateur), true) ?? throw HttpException::introuvable();
    }

    /** Un agent rattache a une equipe de la portee, sinon 404. */
    private function agent(array $utilisateur, int $id): array
    {
        $agent = Utilisateur::parId($id);
        if ($agent === null || $agent['role'] !== 'agent' || $agent['equipe_id'] === null) {
            throw HttpException::introuvable();
        }
        $this->equipe($utilisateur, (int) $agent['equipe_id']);

        return $agent;
    }

    private function controler(int $commune, array $champs, int $sauf = 0): array
    {
        $nom = mb_scrub(trim((string) ($champs['nom'] ?? '')));
        $vehicule = mb_scrub(trim((string) ($champs['vehicule'] ?? '')));
        $capacite = filter_var($champs['capacite'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $erreurs = [];
        if ($nom === '' || mb_strlen($nom) > 80) {
            $erreurs['nom'] = 'Le nom est obligatoire (80 caractères maximum).';
        } elseif (Equipe::nomPris($commune, $nom, $sauf)) {
            $erreurs['nom'] = 'Une équipe porte déjà ce nom.';
        }
        if (mb_strlen($vehicule) > 80) {
            $erreurs['vehicule'] = '80 caractères maximum.';
        }
        if ($capacite === false) {
            $erreurs['capacite'] = 'Entre 1 et 100 étapes.';
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return ['nom' => $nom, 'vehicule' => $vehicule === '' ? null : $vehicule, 'capacite' => $capacite];
    }

    private function journaliser(
        array $utilisateur,
        string $action,
        string $entite,
        int $id,
        ?array $avant,
        ?array $apres,
        Request $requete
    ): void {
        $this->audit->enregistrer($action, $entite, $id, $avant, $apres, (int) $utilisateur['id'], $requete);
    }
}
