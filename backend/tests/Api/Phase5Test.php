<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Core\Database;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Models\JetonApi;
use App\Models\Notification;
use App\Models\Signalement;
use App\Services\CronService;
use App\Services\CsvService;
use App\Services\NotificationService;
use App\Services\PushService;
use App\Services\StatistiqueService;
use PHPUnit\Framework\TestCase;

/** Criteres de sortie de la phase 5. Tout est annule apres chaque test. */
final class Phase5Test extends TestCase
{
    private const ADMIN = '+2250700000001';
    private const SUPERVISEUR = '+2250700000002';
    private const ANGE = '+2250700000005';
    private const JETON_PUSH = 'ExponentPushToken[test-zero-tas]';

    private Kernel $kernel;
    private int $numero = 0;
    private int $appel = 0;

    protected function setUp(): void
    {
        $router = new Router();
        (require BASE_PATH . '/config/routes.php')($router);
        $this->kernel = new Kernel($router);
        Database::pdo()->beginTransaction();
        Database::requete('DELETE FROM tournee_etapes');
        Database::requete('DELETE FROM tournees');
        Database::requete('DELETE FROM signalements');
        Database::requete('DELETE FROM notifications');
        Database::requete('DELETE FROM appareils_push');
        Database::requete("UPDATE utilisateurs SET statut = 'actif', doit_changer_mot_de_passe = 0,
            echecs_connexion = 0, verrouille_jusqua = NULL, nb_signalements_rejetes = 0");
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        Database::pdo()->rollBack();
        $_SESSION = [];
    }

    // --- Push ---

    public function testAppareilPuisPushAuRamassage(): void
    {
        $habitant = $this->utilisateur(self::ANGE);
        $jeton = JetonApi::creer($habitant, 'tests');
        self::assertSame(422, $this->api('POST', '/api/v1/appareils', $jeton, ['jeton_push' => 'abc', 'plateforme' => 'android'])->statut);
        self::assertSame(401, $this->api('POST', '/api/v1/appareils', 'faux', ['jeton_push' => self::JETON_PUSH, 'plateforme' => 'android'])->statut);
        self::assertSame(200, $this->api('POST', '/api/v1/appareils', $jeton, ['jeton_push' => self::JETON_PUSH, 'plateforme' => 'android'])->statut);

        $id = $this->signalement('ramasse');
        (new NotificationService())->notifier([$habitant], $id, 'Tas ramassé', 'Ton signalement est traité.');
        $ligne = Database::requete('SELECT id, canal, envoye FROM notifications')->fetch();
        self::assertSame('push', $ligne['canal']);

        $envoyes = [];
        $service = new PushService(static function (array $messages) use (&$envoyes): array {
            $envoyes = $messages;

            return [['status' => 'ok']];
        });

        self::assertSame(1, $service->envoyer([(int) $ligne['id']]));
        self::assertSame(self::JETON_PUSH, $envoyes[0]['to']);
        self::assertSame(['signalement_id' => $id], $envoyes[0]['data']);
        self::assertSame(1, (int) $this->valeur('SELECT envoye FROM notifications'));
        self::assertSame(0, $service->envoyer([(int) $ligne['id']]), 'Pas de second envoi.');
    }

    public function testAppareilInconnuDExpoEstDesactive(): void
    {
        $habitant = $this->utilisateur(self::ANGE);
        $this->api('POST', '/api/v1/appareils', JetonApi::creer($habitant, 'tests'), ['jeton_push' => self::JETON_PUSH, 'plateforme' => 'android']);
        (new NotificationService())->notifier([$habitant], null, 'Essai', 'Essai');
        $ids = [(int) $this->valeur('SELECT id FROM notifications')];

        $service = new PushService(static fn (): array => [['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]);

        self::assertSame(0, $service->envoyer($ids));
        self::assertSame(0, (int) $this->valeur('SELECT actif FROM appareils_push'));
        self::assertSame(0, (int) $this->valeur('SELECT envoye FROM notifications'));
    }

    public function testTelephoneRepriParUnAutreCompte(): void
    {
        $premier = $this->utilisateur(self::ANGE);
        $second = $this->utilisateur('+2250700000006');
        foreach ([$premier, $second] as $habitant) {
            $this->api('POST', '/api/v1/appareils', JetonApi::creer($habitant, 'tests'), ['jeton_push' => self::JETON_PUSH, 'plateforme' => 'android']);
        }

        self::assertSame(1, $this->compter('appareils_push'));
        self::assertSame($second, (int) $this->valeur('SELECT utilisateur_id FROM appareils_push'));
        (new NotificationService())->notifier([$premier], null, 'Essai', 'Essai');
        self::assertSame('interne', $this->valeur('SELECT canal FROM notifications'));
    }

    // --- Statistiques ---

    public function testTauxCorrespondAuCalculManuel(): void
    {
        // 8 signalements : 3 ramasses (apres 1, 2 et 3 jours), 1 valide, 1 assigne, 1 reporte,
        // 1 rejete, 1 en attente. Valides = 6, ramasses = 3 : 50 %, delai moyen 2,0 j.
        foreach ([1, 2, 3] as $jours) {
            $this->signalement('ramasse', $jours);
        }
        foreach (['valide', 'assigne', 'impossible', 'rejete', 'en_attente'] as $statut) {
            $this->signalement($statut);
        }
        $service = new StatistiqueService();
        [$du, $au] = $service->periode([]);

        $s = $service->tableau($du, $au, null);

        self::assertSame(8, $s['signales']);
        self::assertSame(6, $s['valides']);
        self::assertSame(3, $s['ramasses']);
        self::assertSame(50, $s['taux']);
        self::assertSame(1, (int) $s['ecartes']);
        self::assertSame('2,0 j', StatistiqueService::jours($s['delai_secondes']));
        self::assertCount(30, $s['jours']);

        $this->connecter(self::ADMIN);
        $page = $this->aller('/statistiques');
        self::assertSame(200, $page->statut);
        self::assertStringContainsString('taux 50 % : 3 sur 6 validés', $page->corps);
        self::assertStringNotContainsString(' style="', $page->corps);
    }

    public function testExportsSansDonneePersonnelleEtDansLaPortee(): void
    {
        $this->signalement('valide', 0, '=HYPERLINK("http://exemple.test")');
        $this->connecter(self::SUPERVISEUR);

        $csv = $this->aller('/statistiques/export.csv', ['type' => 'signalements']);
        self::assertSame(200, $csv->statut);
        self::assertStringContainsString('SIG-P5-00001', $csv->corps);
        self::assertStringContainsString("'=HYPERLINK", $csv->corps);
        self::assertStringNotContainsString('Kouassi', $csv->corps);
        self::assertStringNotContainsString(self::ANGE, $csv->corps);
        self::assertSame(1, $this->compter('journal_audit', "action = 'statistiques.exporter' AND utilisateur_id = ?", [$this->utilisateur(self::SUPERVISEUR)]));
        self::assertSame(200, $this->aller('/statistiques/export.csv', ['type' => 'tournees'])->statut);
        self::assertSame(200, $this->aller('/statistiques/export.csv', ['type' => 'quartiers'])->statut);
        self::assertSame(404, $this->aller('/statistiques/export.csv', ['type' => 'utilisateurs'])->statut);

        Database::requete("INSERT INTO communes (nom) VALUES ('Commune de test')");
        Database::requete('UPDATE utilisateurs SET commune_id = ? WHERE telephone = ?', [(int) Database::pdo()->lastInsertId(), self::SUPERVISEUR]);
        self::assertStringNotContainsString('SIG-P5', $this->aller('/statistiques/export.csv', ['type' => 'signalements'])->corps);
    }

    public function testPeriodeToujoursBornee(): void
    {
        $service = new StatistiqueService();

        [$du, $au] = $service->periode(['du' => '2000-01-01', 'au' => '2026-12-10']);
        self::assertSame(['2025-12-10', '2026-12-10'], [$du, $au]);
        self::assertSame(['2026-01-01', '2026-02-01'], $service->periode(['du' => '2026-02-01', 'au' => '2026-01-01']));
        self::assertCount(2, $service->periode(['du' => "' OR 1=1", 'au' => ['x']]));
        // Une longitude negative reste un nombre dans le tableur.
        self::assertStringContainsString("
-5.2700", CsvService::ecrire([['lng' => '-5.2700']]));
    }

    // --- Journal d'audit ---

    public function testJournalRefuseModificationEtSuppression(): void
    {
        $this->connecter(self::ADMIN);
        $this->aller('/journal/export.csv');
        $avant = $this->compter('journal_audit');
        self::assertGreaterThan(0, $avant);

        foreach (["UPDATE journal_audit SET action = 'efface'", 'DELETE FROM journal_audit'] as $sql) {
            try {
                Database::requete($sql);
                self::fail("Requete acceptee : $sql");
            } catch (\PDOException $e) {
                self::assertSame('45000', $e->getCode());
            }
        }
        self::assertSame($avant, $this->compter('journal_audit'));
        self::assertSame(404, $this->poster('/journal')->statut);
    }

    // --- Cron ---

    public function testCronExecuteEtJournalise(): void
    {
        $ancien = $this->signalement('valide', 3);
        Database::requete('UPDATE signalements SET score_priorite = 0 WHERE id = ?', [$ancien]);
        $enRetard = $this->signalement('en_attente', 3);
        $service = new CronService();

        self::assertSame(['recalcules' => 1], $service->executer('priorites'));
        self::assertGreaterThan(0, (int) $this->valeur('SELECT score_priorite FROM signalements WHERE id = ?', [$ancien]));
        self::assertSame(['en_retard' => 1], $service->executer('rappels'));
        self::assertSame(1, $this->compter('notifications', "titre = 'Signalements en attente' AND utilisateur_id = ?", [$this->utilisateur(self::SUPERVISEUR)]));
        $service->executer('purge');
        $service->executer('push');
        self::assertNotNull($this->valeur('SELECT id FROM signalements WHERE id = ?', [$enRetard]));

        foreach (['priorites' => 1, 'rappels' => 1, 'purge' => 1, 'push' => 0] as $tache => $lignes) {
            self::assertSame($lignes, $this->compter('journal_audit', 'action = ? AND utilisateur_id IS NULL AND cree_le >= ?', [
                "cron.$tache", gmdate('Y-m-d H:i:s', time() - 5),
            ]), $tache);
        }
        self::assertStringContainsString('push {"envoyes":0}', (string) file_get_contents(BASE_PATH . '/storage/logs/cron-' . gmdate('Y-m-d') . '.log'));
    }

    // --- Administration ---

    public function testPagesReserveesAuxBonsRoles(): void
    {
        $this->connecter(self::SUPERVISEUR);
        foreach (['/utilisateurs', '/parametres', '/journal', '/journal/export.csv'] as $chemin) {
            self::assertSame(403, $this->aller($chemin)->statut, $chemin);
        }
        self::assertSame(403, $this->poster('/parametres', [])->statut);
        self::assertSame(403, $this->poster('/utilisateurs/' . $this->utilisateur(self::ADMIN) . '/statut', ['statut' => 'suspendu'])->statut);
        self::assertStringNotContainsString('href="/parametres"', $this->aller('/statistiques')->corps);

        $this->connecter(self::ADMIN);
        Database::requete("UPDATE utilisateurs SET nom = '<script>alert(1)</script>' WHERE telephone = ?", [self::ANGE]);
        foreach (['/utilisateurs', '/parametres', '/journal', '/statistiques', '/mot-de-passe'] as $chemin) {
            $page = $this->aller($chemin);
            self::assertSame(200, $page->statut, $chemin);
            self::assertStringNotContainsString('<script>alert', $page->corps, $chemin);
            self::assertStringNotContainsString(' style="', $page->corps, $chemin);
        }
        self::assertSame(200, $this->aller('/utilisateurs', ['modifier' => (string) $this->utilisateur(self::SUPERVISEUR)])->statut);
        self::assertStringContainsString(self::ANGE, $this->aller('/utilisateurs', ['nom' => '07 00 00 00 05'])->corps);
        self::assertStringContainsString('Aucun compte', $this->aller('/utilisateurs', ['nom' => '%'])->corps);
    }

    public function testSuspensionEtReactivation(): void
    {
        $habitant = $this->utilisateur(self::ANGE);
        $jeton = JetonApi::creer($habitant, 'tests');
        $this->connecter(self::ADMIN);

        self::assertSame(409, $this->poster('/utilisateurs/' . $this->utilisateur(self::ADMIN) . '/statut', ['statut' => 'suspendu'])->statut);
        self::assertSame(302, $this->poster("/utilisateurs/$habitant/statut", ['statut' => 'suspendu'])->statut);
        self::assertSame(401, $this->api('GET', '/api/v1/moi', $jeton)->statut);

        Database::requete('UPDATE utilisateurs SET nb_signalements_rejetes = 5 WHERE id = ?', [$habitant]);
        self::assertSame(302, $this->poster("/utilisateurs/$habitant/statut", ['statut' => 'actif'])->statut);
        self::assertSame(0, (int) $this->valeur('SELECT nb_signalements_rejetes FROM utilisateurs WHERE id = ?', [$habitant]));
        self::assertSame(2, $this->compter('journal_audit', "action = 'utilisateur.statut' AND entite_id = ? AND cree_le >= ?", [
            (string) $habitant, gmdate('Y-m-d H:i:s', time() - 5),
        ]));
    }

    public function testNouveauCompteDoitChangerSonMotDePasse(): void
    {
        $this->connecter(self::ADMIN);
        $compte = [
            'role' => 'superviseur', 'commune_id' => '1', 'nom' => 'Test', 'prenoms' => 'Superviseur',
            'telephone' => '07 99 00 00 09', 'email' => 'nouveau@exemple.test', 'mot_de_passe' => 'provisoire-2026',
        ];
        self::assertSame(422, $this->poster('/utilisateurs', ['role' => 'agent'] + $compte)->statut);
        self::assertSame(422, $this->poster('/utilisateurs', ['mot_de_passe' => 'court'] + $compte)->statut);
        self::assertSame(302, $this->poster('/utilisateurs', $compte)->statut);
        self::assertSame(422, $this->poster('/utilisateurs', $compte)->statut);

        $this->connecter('+2250799000009');
        $reponse = $this->aller('/');
        self::assertSame(302, $reponse->statut);
        self::assertSame('/mot-de-passe', $reponse->entetes['Location']);

        $saisie = ['actuel' => 'provisoire-2026', 'nouveau' => 'mon-secret-2026', 'confirmation' => 'autre-chose-2026'];
        self::assertSame(422, $this->poster('/mot-de-passe', $saisie)->statut);
        self::assertSame(302, $this->poster('/mot-de-passe', ['confirmation' => 'mon-secret-2026'] + $saisie)->statut);
        $_SESSION['csrf'] = 'jeton-csrf';
        self::assertSame(200, $this->aller('/')->statut);
    }

    public function testParametresBornesEtJournalises(): void
    {
        $this->connecter(self::ADMIN);
        $saisie = Database::requete('SELECT cle, valeur FROM parametres')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $bonus = json_decode($saisie['priorite_bonus_taille'], true);
        foreach ($bonus as $taille => $points) {
            $saisie["bonus_$taille"] = (string) $points;
        }
        $lignes = fn (): int => $this->compter('journal_audit', "action = 'parametre.modifier'");
        $avant = $lignes();

        self::assertSame(422, $this->poster('/parametres', ['otp_duree_minutes' => '600'] + $saisie)->statut);
        self::assertSame(422, $this->poster('/parametres', ['seuil_suspension_rejets' => '0'] + $saisie)->statut);
        self::assertSame(422, $this->poster('/parametres', ['depot_lat' => '95'] + $saisie)->statut);
        self::assertSame($avant, $lignes());

        self::assertSame(302, $this->poster('/parametres', ['rayon_doublon_m' => '45', 'photo_taille_max_ko' => '999999'] + $saisie)->statut);
        self::assertSame('45', $this->valeur("SELECT valeur FROM parametres WHERE cle = 'rayon_doublon_m'"));
        self::assertSame('5120', $this->valeur("SELECT valeur FROM parametres WHERE cle = 'photo_taille_max_ko'"));
        self::assertSame($avant + 1, $lignes());

        $type = ['libelle' => 'Pneus', 'code' => 'pneus', 'poids_priorite' => '12', 'couleur_hex' => '#112233', 'actif' => '1'];
        self::assertSame(422, $this->poster('/parametres/types', ['couleur_hex' => 'red"><x'] + $type)->statut);
        self::assertSame(302, $this->poster('/parametres/types', $type)->statut);
        self::assertSame(422, $this->poster('/parametres/types', $type)->statut);
        $id = (int) $this->valeur("SELECT id FROM types_dechets WHERE code = 'pneus'");
        self::assertSame(302, $this->poster("/parametres/types/$id", ['libelle' => 'Vieux pneus', 'actif' => ''] + $type)->statut);
        self::assertSame(0, (int) $this->valeur('SELECT actif FROM types_dechets WHERE id = ?', [$id]));
    }

    public function testEnvoiDifferreApresValidation(): void
    {
        Database::pdo()->rollBack();
        $appels = [];
        Database::transaction(static function () use (&$appels): void {
            Database::apresValidation(static function () use (&$appels): void {
                $appels[] = 'valide';
            });
            self::assertSame([], $appels);
        });
        try {
            Database::transaction(static function () use (&$appels): void {
                Database::apresValidation(static function () use (&$appels): void {
                    $appels[] = 'annule';
                });
                throw new \RuntimeException('annulation');
            });
        } catch (\RuntimeException) {
        }
        Database::pdo()->beginTransaction();

        self::assertSame(['valide'], $appels);
    }

    // --- Outils ---

    private function signalement(string $statut, int $ageJours = 0, ?string $repere = null): int
    {
        $cree = gmdate('Y-m-d H:i:s', time() - $ageJours * 86400);
        $id = Signalement::inserer([
            'reference' => sprintf('SIG-P5-%05d', ++$this->numero),
            'habitant_id' => $this->utilisateur(self::ANGE),
            'quartier_id' => (int) $this->valeur('SELECT MIN(id) FROM quartiers WHERE commune_id = 1'),
            'type_dechet_id' => 1,
            'latitude' => 6.825,
            'longitude' => -5.27,
            'precision_m' => 5,
            'repere' => $repere,
            'commentaire' => null,
            'taille' => 'moyen',
            'score_priorite' => 20,
            'cree_le' => $cree,
        ]);
        Database::requete(
            'UPDATE signalements SET statut = ?, ramasse_le = ? WHERE id = ?',
            [$statut, $statut === 'ramasse' ? gmdate('Y-m-d H:i:s', strtotime("$cree UTC") + $ageJours * 86400) : null, $id]
        );

        return $id;
    }

    private function utilisateur(string $telephone): int
    {
        return (int) $this->valeur('SELECT id FROM utilisateurs WHERE telephone = ?', [$telephone]);
    }

    private function connecter(string $telephone): void
    {
        $_SESSION = ['utilisateur_id' => $this->utilisateur($telephone), 'csrf' => 'jeton-csrf'];
    }

    private function api(string $methode, string $chemin, string $jeton, array $post = []): Response
    {
        return $this->kernel->traiter(new Request($methode, $chemin, $post, [], ['authorization' => "Bearer $jeton"], $this->ip()));
    }

    private function aller(string $chemin, array $query = []): Response
    {
        return $this->kernel->traiter(new Request('GET', $chemin, [], $query, [], $this->ip()));
    }

    private function poster(string $chemin, array $post = []): Response
    {
        return $this->kernel->traiter(new Request('POST', $chemin, $post + ['_csrf' => 'jeton-csrf'], [], [], $this->ip()));
    }

    /** Une adresse par appel : la limitation de debit n'est pas l'objet de ces tests. */
    private function ip(): string
    {
        return '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . (++$this->appel % 255);
    }

    private function valeur(string $sql, array $params = []): mixed
    {
        return Database::requete($sql, $params)->fetchColumn();
    }

    private function compter(string $table, string $condition = '1 = 1', array $params = []): int
    {
        return (int) $this->valeur("SELECT COUNT(*) FROM $table WHERE $condition", $params);
    }
}
