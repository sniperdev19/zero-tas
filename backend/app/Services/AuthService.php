<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\Request;
use App\Models\CodeOtp;
use App\Models\JetonApi;
use App\Models\Referentiel;
use App\Models\Utilisateur;

/** Connexion web : email + mot de passe, puis code SMS (securite.md §1). */
final class AuthService
{
    private const MAX_ECHECS = 5;
    private const VERROU_MINUTES = 15;
    private const MAX_ESSAIS_CODE = 5;
    private const MAX_CODES_IP_HEURE = 10;
    private const MOTS_DE_PASSE_COURANTS = [
        '1234567890', '0123456789', 'azertyuiop', 'qwertyuiop', 'motdepasse', 'password123',
        'motdepasse1', 'administrateur', 'yamoussoukro', 'abidjan2026', 'zerotas2026',
    ];

    public function __construct(
        private readonly SmsService $sms = new SmsService(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    /**
     * Verifie le mot de passe et envoie le code SMS.
     * Retourne l'identifiant du compte, ou null (cause volontairement non precisee).
     */
    public function verifierMotDePasse(string $email, string $motDePasse, Request $requete): ?int
    {
        $u = Utilisateur::parEmail($email);
        // Hachage factice : meme temps de reponse pour un email inconnu.
        $correct = password_verify($motDePasse, $u['mot_de_passe'] ?? self::hacheFactice());

        $verrouille = $u !== null && $u['verrouille_jusqua'] !== null
            && $u['verrouille_jusqua'] > gmdate('Y-m-d H:i:s');

        if ($u === null || !$correct || $verrouille || $u['statut'] !== 'actif' || !$u['acces_web']) {
            if ($u !== null && !$correct && !$verrouille) {
                Utilisateur::compterEchec((int) $u['id'], self::MAX_ECHECS, self::VERROU_MINUTES);
            }
            $this->audit->enregistrer(
                'auth.echec',
                'utilisateurs',
                $u['id'] ?? null,
                apres: ['email' => mb_substr(mb_scrub($email), 0, 150)],
                requete: $requete
            );

            return null;
        }

        $this->envoyerCode($u['telephone'], $requete->ip);

        return (int) $u['id'];
    }

    /** Vrai si le code est bon ; la connexion est alors journalisee. */
    public function verifierCode(int $utilisateurId, string $code, Request $requete): bool
    {
        $u = Utilisateur::parId($utilisateurId);
        if ($u === null || $u['statut'] !== 'actif' || !$u['acces_web']) {
            return false;
        }

        $otp = CodeOtp::dernier($u['telephone']);
        if ($otp === null
            || !CodeOtp::consommerEssai((int) $otp['id'], self::MAX_ESSAIS_CODE)
            || !password_verify($code, $otp['code_hash'])
            || !CodeOtp::marquerUtilise((int) $otp['id'])
        ) {
            $this->audit->enregistrer(
                'auth.echec',
                'utilisateurs',
                $utilisateurId,
                apres: ['etape' => 'code_sms'],
                requete: $requete
            );

            return false;
        }

        Utilisateur::connexionReussie($utilisateurId);
        $this->audit->enregistrer(
            'auth.connexion',
            'utilisateurs',
            $utilisateurId,
            apres: ['2fa' => 'sms'],
            utilisateurId: $utilisateurId,
            requete: $requete
        );

        return true;
    }

    /**
     * Connexion habitant sans mot de passe. La reponse est la meme pour un compte
     * qui ne peut pas se connecter ainsi (agent, superviseur, suspendu) : rien n'est envoye.
     * Retourne la duree de validite du code en secondes.
     */
    public function demanderCodeHabitant(string $telephone, Request $requete): int
    {
        $u = Utilisateur::parTelephone($telephone);
        if ($u === null || ($u['role'] === 'habitant' && $u['statut'] === 'actif')) {
            $this->envoyerCode($telephone, $requete->ip);
        }

        return (int) (Referentiel::parametres(['otp_duree_minutes'])['otp_duree_minutes'] ?? 5) * 60;
    }

    /** @return array{jeton: string, utilisateur_id: int}|null */
    public function connecterHabitant(string $telephone, string $code, Request $requete): ?array
    {
        $u = Utilisateur::parTelephone($telephone);
        $otp = CodeOtp::dernier($telephone);

        if (($u !== null && ($u['role'] !== 'habitant' || $u['statut'] !== 'actif'))
            || $otp === null
            || !CodeOtp::consommerEssai((int) $otp['id'], self::MAX_ESSAIS_CODE)
            || !password_verify($code, $otp['code_hash'])
            || !CodeOtp::marquerUtilise((int) $otp['id'])
        ) {
            $this->audit->enregistrer('auth.echec', 'utilisateurs', $u['id'] ?? null, requete: $requete);

            return null;
        }

        $id = $u === null ? Utilisateur::creerHabitant($telephone) : (int) $u['id'];
        Utilisateur::consentir($id);
        Utilisateur::connexionReussie($id);
        $this->audit->enregistrer(
            $u === null ? 'utilisateur.creer' : 'auth.connexion',
            'utilisateurs',
            $id,
            utilisateurId: $id,
            requete: $requete
        );

        return [
            'jeton' => JetonApi::creer($id, mb_substr(mb_scrub($requete->entete('user-agent')), 0, 120)),
            'utilisateur_id' => $id,
        ];
    }

    /** « 07 00 00 00 05 » devient « +2250700000005 ». */
    public static function normaliserTelephone(string $telephone): string
    {
        $telephone = preg_replace('/[\s.\-]/', '', $telephone);

        return preg_match('/^\d{10}$/D', $telephone) ? '+225' . $telephone : $telephone;
    }

    /**
     * Connexion agent : telephone et mot de passe. Null sans preciser la cause.
     * @return array{jeton: string, utilisateur_id: int}|null
     */
    public function connecterAgent(string $telephone, string $motDePasse, Request $requete): ?array
    {
        $u = Utilisateur::parTelephone($telephone);
        $correct = password_verify($motDePasse, $u['mot_de_passe'] ?? self::hacheFactice());
        $verrouille = $u !== null && $u['verrouille_jusqua'] !== null
            && $u['verrouille_jusqua'] > gmdate('Y-m-d H:i:s');

        if ($u === null || !$correct || $verrouille || $u['statut'] !== 'actif' || $u['role'] !== 'agent') {
            // Seul un compte agent compte l'echec : sinon on verrouillerait la connexion web d'un superviseur.
            if ($u !== null && $u['role'] === 'agent' && !$correct && !$verrouille) {
                Utilisateur::compterEchec((int) $u['id'], self::MAX_ECHECS, self::VERROU_MINUTES);
            }
            $this->audit->enregistrer('auth.echec', 'utilisateurs', $u['id'] ?? null, requete: $requete);

            return null;
        }

        $id = (int) $u['id'];
        Utilisateur::connexionReussie($id);
        $this->audit->enregistrer('auth.connexion', 'utilisateurs', $id, utilisateurId: $id, requete: $requete);

        return ['jeton' => $this->jeton($id, $requete), 'utilisateur_id' => $id];
    }

    /** Ferme toutes les sessions et en rouvre une : retourne le nouveau jeton. */
    public function changerMotDePasse(array $utilisateur, string $actuel, string $nouveau, Request $requete): string
    {
        $this->remplacerMotDePasse($utilisateur, $actuel, $nouveau, $requete);

        return $this->jeton((int) $utilisateur['id'], $requete);
    }

    /** Verifie l'ancien, enregistre le nouveau et revoque les jetons mobiles. */
    public function remplacerMotDePasse(array $utilisateur, string $actuel, string $nouveau, Request $requete): void
    {
        $id = (int) $utilisateur['id'];
        if (!password_verify($actuel, $utilisateur['mot_de_passe'] ?? self::hacheFactice())) {
            throw HttpException::validation(['actuel' => 'Mot de passe actuel incorrect.']);
        }
        if ($actuel === $nouveau) {
            throw HttpException::validation(['nouveau' => 'Choisis un mot de passe différent de l\'actuel.']);
        }
        try {
            $hache = $this->hacherMotDePasse($nouveau);
        } catch (HttpException $e) {
            throw HttpException::validation(['nouveau' => $e->getMessage()]);
        }
        Utilisateur::definirMotDePasse($id, $hache);
        JetonApi::revoquerTous($id);
        $this->audit->enregistrer('utilisateur.mot_de_passe', 'utilisateurs', $id, utilisateurId: $id, requete: $requete);
    }

    private function jeton(int $utilisateurId, Request $requete): string
    {
        return JetonApi::creer($utilisateurId, mb_substr(mb_scrub($requete->entete('user-agent')), 0, 120));
    }

    public function hacherMotDePasse(string $motDePasse): string
    {
        if (mb_strlen($motDePasse) < 10) {
            throw HttpException::regleMetier('Le mot de passe doit contenir au moins 10 caractères.');
        }
        if (in_array(mb_strtolower($motDePasse), self::MOTS_DE_PASSE_COURANTS, true)) {
            throw HttpException::regleMetier('Ce mot de passe est trop courant.');
        }

        return password_hash($motDePasse, PASSWORD_ARGON2ID);
    }

    private function envoyerCode(string $telephone, string $ip): void
    {
        $parametres = Referentiel::parametres(['otp_max_par_heure', 'otp_duree_minutes']);

        if (CodeOtp::envoisRecents('telephone', $telephone) >= (int) ($parametres['otp_max_par_heure'] ?? 3)
            || CodeOtp::envoisRecents('ip', $ip) >= self::MAX_CODES_IP_HEURE
        ) {
            throw HttpException::tropDeRequetes();
        }

        $minutes = (int) ($parametres['otp_duree_minutes'] ?? 5);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        CodeOtp::creer($telephone, password_hash($code, PASSWORD_DEFAULT), $minutes, $ip);
        $this->sms->envoyer($telephone, "Zéro Tas : votre code est $code (valable $minutes min).");
    }

    private static function hacheFactice(): string
    {
        static $hache = null;

        return $hache ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_ARGON2ID);
    }
}
