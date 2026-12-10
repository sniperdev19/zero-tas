<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Core\Database;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Models\Signalement;
use PHPUnit\Framework\TestCase;

/** Criteres de sortie de la phase 3. Tout est annule apres chaque test. */
final class BackOfficeTest extends TestCase
{
    private const ADMIN = '+2250700000001';
    private const SUPERVISEUR = '+2250700000002';
    private const ANGE = '+2250700000005';

    private Kernel $kernel;
    private array $temporaires = [];
    private int $numero = 0;

    protected function setUp(): void
    {
        $router = new Router();
        (require BASE_PATH . '/config/routes.php')($router);
        $this->kernel = new Kernel($router);
        Database::pdo()->beginTransaction();
        Database::requete('DELETE FROM tournee_etapes');
        Database::requete('DELETE FROM signalements');
        Database::requete('UPDATE utilisateurs SET nb_signalements_rejetes = 0, statut = \'actif\'');
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        Database::pdo()->rollBack();
        $_SESSION = [];
        array_map('unlink', array_filter($this->temporaires, 'is_file'));
    }

    // --- Criteres de sortie ---

    public function testValiderChangeLeStatutAvecHistoriqueEtJournal(): void
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);

        $reponse = $this->poster("/signalements/$id/valider");

        self::assertSame("/signalements/$id", $reponse->entetes['Location'] ?? null);
        self::assertSame('valide', $this->valeur('SELECT statut FROM signalements WHERE id = ?', [$id]));
        self::assertSame(1, $this->compter('historique_statuts', 'signalement_id = ?', [$id]));
        self::assertSame(1, $this->compter('journal_audit', "action = 'signalement.valider' AND entite_id = ?", [$id]));
        self::assertSame(1, $this->compter('notifications', 'signalement_id = ?', [$id]));
    }

    public function testRejetSansMotifRefuse(): void
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);

        $reponse = $this->poster("/signalements/$id/rejeter", ['motif' => '   ']);

        self::assertSame(422, $reponse->statut);
        self::assertStringContainsString('Le motif est obligatoire', $reponse->corps);
        self::assertSame('en_attente', $this->valeur('SELECT statut FROM signalements WHERE id = ?', [$id]));
        self::assertSame(0, $this->compter('historique_statuts', 'signalement_id = ?', [$id]));
        self::assertSame(0, $this->compter('journal_audit', "entite = 'signalements' AND entite_id = ?", [$id]));
    }

    public function testRejetAvecMotif(): void
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);

        $this->poster("/signalements/$id/rejeter", ['motif' => 'Photo floue']);

        self::assertSame('Photo floue', $this->valeur('SELECT motif_rejet FROM signalements WHERE id = ?', [$id]));
        self::assertSame(1, $this->compter('historique_statuts', "signalement_id = ? AND nouveau_statut = 'rejete'", [$id]));
        self::assertSame(1, $this->compter('journal_audit', "action = 'signalement.rejeter' AND entite_id = ?", [$id]));
        self::assertSame(1, $this->rejets());
    }

    public function testDoublon(): void
    {
        $origine = $this->signalement();
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);
        $reference = $this->valeur('SELECT reference FROM signalements WHERE id = ?', [$origine]);

        self::assertSame(422, $this->poster("/signalements/$id/doublon", ['reference' => 'SIG-0000-00000'])->statut);
        self::assertSame(422, $this->poster("/signalements/$origine/doublon", ['reference' => $reference])->statut);
        $this->poster("/signalements/$id/doublon", ['reference' => $reference]);

        self::assertSame($origine, (int) $this->valeur('SELECT doublon_de_id FROM signalements WHERE id = ?', [$id]));
        self::assertSame('doublon', $this->valeur('SELECT statut FROM signalements WHERE id = ?', [$id]));
        self::assertSame(1, $this->compter('historique_statuts', 'signalement_id = ?', [$id]));
        self::assertSame(1, $this->compter('journal_audit', "action = 'signalement.doublon' AND entite_id = ?", [$id]));
        // Un doublon n'est pas un faux signalement.
        self::assertSame(0, $this->rejets());
    }

    public function testDecisionDejaPrise409(): void
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);
        $this->poster("/signalements/$id/valider");

        $reponse = $this->poster("/signalements/$id/rejeter", ['motif' => 'Trop tard']);

        self::assertSame(409, $reponse->statut);
        self::assertSame('valide', $this->valeur('SELECT statut FROM signalements WHERE id = ?', [$id]));
    }

    public function testSuspensionAuSeuilDeRejets(): void
    {
        Database::requete('UPDATE utilisateurs SET nb_signalements_rejetes = 4 WHERE telephone = ?', [self::ANGE]);
        Database::requete(
            'INSERT INTO jetons_api (utilisateur_id, jeton_hash, expire_le)
             SELECT id, ?, ? FROM utilisateurs WHERE telephone = ?',
            [hash('sha256', 'jeton-suspension'), gmdate('Y-m-d H:i:s', time() + 3600), self::ANGE]
        );
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);

        $this->poster("/signalements/$id/rejeter", ['motif' => 'Faux signalement']);

        self::assertSame('suspendu', $this->valeur('SELECT statut FROM utilisateurs WHERE telephone = ?', [self::ANGE]));
        self::assertSame(0, $this->compter('jetons_api', 'jeton_hash = ? AND revoque_le IS NULL', [hash('sha256', 'jeton-suspension')]));
        self::assertGreaterThan(0, $this->compter('journal_audit', "action = 'utilisateur.suspendre'"));
        self::assertSame(1, $this->compter('notifications', "titre = 'Compte suspendu'"));
    }

    public function testCarteDonneLaCouleurDuType(): void
    {
        $this->signalement(type: 1);
        $this->signalement(type: 6);
        $this->connecter(self::SUPERVISEUR);

        $points = json_decode($this->aller('/carte/donnees')->corps, true)['data'];
        $couleurs = Database::requete('SELECT couleur_hex FROM types_dechets WHERE id IN (1, 6) ORDER BY id')
            ->fetchAll(\PDO::FETCH_COLUMN);

        self::assertEqualsCanonicalizing($couleurs, array_column($points, 'couleur'));
        self::assertNotSame($points[0]['couleur'], $points[1]['couleur']);
        self::assertStringNotContainsString('Kouassi', json_encode($points));
    }

    // --- Droits et portee ---

    public function testSuperviseurDuneAutreCommune404(): void
    {
        Database::requete("INSERT INTO communes (nom) VALUES ('Commune de test')");
        $autre = (int) Database::pdo()->lastInsertId();
        Database::requete('UPDATE utilisateurs SET commune_id = ? WHERE telephone = ?', [$autre, self::SUPERVISEUR]);
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);

        self::assertSame(404, $this->aller("/signalements/$id")->statut);
        self::assertSame(404, $this->aller("/signalements/$id/photo")->statut);
        self::assertSame(404, $this->poster("/signalements/$id/valider")->statut);
        self::assertSame(404, $this->poster("/signalements/$id/rejeter", ['motif' => 'x'])->statut);
        self::assertSame([], json_decode($this->aller('/carte/donnees')->corps, true)['data']);

        // Un tas hors zone reste visible de tous les superviseurs.
        $horsZone = $this->signalement(quartier: null);
        self::assertSame(200, $this->aller("/signalements/$horsZone")->statut);
    }

    public function testAdminConsulteMaisNeDecidePas(): void
    {
        $id = $this->signalement();
        $this->connecter(self::ADMIN);

        self::assertSame(200, $this->aller("/signalements/$id")->statut);
        self::assertSame(403, $this->poster("/signalements/$id/valider")->statut);
    }

    public function testSansCsrfRefuse(): void
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);

        self::assertSame(403, $this->appeler('POST', "/signalements/$id/valider")->statut);
    }

    public function testSansSessionRedirige(): void
    {
        foreach (['/signalements', '/carte', '/carte/donnees', '/quartiers', '/signalements/1/photo'] as $chemin) {
            self::assertSame('/connexion', $this->aller($chemin)->entetes['Location'] ?? null, $chemin);
        }
    }

    // --- Ecrans ---

    public function testEcransAffichentEtEchappent(): void
    {
        $id = $this->signalement(repere: '<script>alert(1)</script>');
        $this->signalement();
        $this->connecter(self::SUPERVISEUR);

        $chemins = ['/', '/signalements', "/signalements/$id", '/carte', '/quartiers'];
        foreach ($chemins as $chemin) {
            $reponse = $this->aller($chemin);
            self::assertSame(200, $reponse->statut, $chemin);
            self::assertStringNotContainsString('<script>alert', $reponse->corps, $chemin);
            // La CSP interdit les styles en ligne : ils seraient ignores par le navigateur.
            self::assertStringNotContainsString(' style="', $reponse->corps, $chemin);
        }
        self::assertStringContainsString('&lt;script&gt;', $this->aller("/signalements/$id")->corps);
        $filtree = $this->aller('/signalements', [
            'onglet' => 'valide', 'quartier_id' => '2', 'du' => '2026-01-01', 'q' => "%' OR 1=1 --", 'tri' => 'x;DROP', 'page' => '99',
        ]);
        self::assertSame(200, $filtree->statut);
        self::assertStringContainsString('Aucun signalement ne correspond', $filtree->corps);
    }

    // --- Quartiers ---

    public function testImportDeContours(): void
    {
        $this->connecter(self::ADMIN);
        $carre = static fn (float $lng, float $lat): array => ['type' => 'Polygon', 'coordinates' => [[
            [$lng - .003, $lat - .003], [$lng + .003, $lat - .003], [$lng + .003, $lat + .003],
            [$lng - .003, $lat + .003], [$lng - .003, $lat - .003],
        ]]];
        $entite = static fn (string $nom, array $g): array => ['type' => 'Feature', 'properties' => ['nom' => $nom], 'geometry' => $g];

        // Longitude et latitude inversees : refuse, rien n'est ecrit.
        $inverse = $this->importer([$entite('Habitat', $carre(6.8210, -5.2760))]);
        self::assertSame(422, $inverse->statut);
        self::assertSame(0, $this->compter('quartiers', 'contour_geojson IS NOT NULL'));

        $ok = $this->importer([$entite('Habitat', $carre(-5.2760, 6.8210)), $entite('Atlantide', $carre(0, 0))]);
        self::assertSame('/quartiers', $ok->entetes['Location'] ?? null);
        self::assertSame(1, $this->compter('quartiers', 'contour_geojson IS NOT NULL'));
        self::assertSame(8, $this->compter('quartiers', '1 = 1'));
        self::assertSame(1, $this->compter('journal_audit', "action = 'quartier.contour'"));
        self::assertStringContainsString('Atlantide', $_SESSION['flash']);
    }

    public function testAjoutEtModificationDeQuartier(): void
    {
        $this->connecter(self::ADMIN);
        $champs = ['nom' => 'Nouveau', 'centre_lat' => '6.81', 'centre_lng' => '-5.27', 'actif' => '1'];

        self::assertSame(422, $this->poster('/quartiers', ['nom' => 'Habitat'] + $champs)->statut);
        $this->poster('/quartiers', $champs);
        $id = (int) $this->valeur("SELECT id FROM quartiers WHERE nom = 'Nouveau'");
        $this->poster("/quartiers/$id", ['nom' => 'Renommé'] + $champs);

        self::assertSame('Renommé', $this->valeur('SELECT nom FROM quartiers WHERE id = ?', [$id]));
        self::assertSame(1, $this->compter('journal_audit', "action = 'quartier.modifier' AND entite_id = ?", [$id]));
    }

    public function testSuperviseurNeModifiePasLesQuartiers(): void
    {
        $this->connecter(self::SUPERVISEUR);

        self::assertSame(403, $this->poster('/quartiers', ['nom' => 'X'])->statut);
        self::assertSame(403, $this->poster('/quartiers/1', ['nom' => 'X'])->statut);
        self::assertSame(403, $this->poster('/quartiers/importer')->statut);
    }

    // --- Outils ---

    private function appeler(string $methode, string $chemin, array $post = [], array $query = [], array $fichiers = []): Response
    {
        static $n = 0;
        $ip = 'web-' . getmypid() . '-' . time() . '-' . ++$n;

        return $this->kernel->traiter(new Request($methode, $chemin, $post, $query, [], $ip, '', $fichiers));
    }

    private function aller(string $chemin, array $query = []): Response
    {
        return $this->appeler('GET', $chemin, query: $query);
    }

    private function poster(string $chemin, array $post = [], array $fichiers = []): Response
    {
        return $this->appeler('POST', $chemin, $post + ['_csrf' => $_SESSION['csrf']], fichiers: $fichiers);
    }

    private function importer(array $entites): Response
    {
        $fichier = tempnam(sys_get_temp_dir(), 'geo');
        $this->temporaires[] = $fichier;
        file_put_contents($fichier, json_encode(['type' => 'FeatureCollection', 'features' => $entites]));

        return $this->poster('/quartiers/importer', fichiers: ['contours' => $fichier]);
    }

    private function connecter(string $telephone): void
    {
        $_SESSION['utilisateur_id'] = (int) $this->valeur('SELECT id FROM utilisateurs WHERE telephone = ?', [$telephone]);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    private function signalement(int $type = 1, ?int $quartier = 2, ?string $repere = null): int
    {
        return Signalement::inserer([
            'reference' => sprintf('SIG-2000-%05d', ++$this->numero),
            'habitant_id' => $this->valeur('SELECT id FROM utilisateurs WHERE telephone = ?', [self::ANGE]),
            'quartier_id' => $quartier,
            'type_dechet_id' => $type,
            'latitude' => 6.829,
            'longitude' => -5.269,
            'precision_m' => 6,
            'repere' => $repere,
            'commentaire' => null,
            'taille' => 'moyen',
            'score_priorite' => 15,
            'cree_le' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function valeur(string $sql, array $params = []): mixed
    {
        return Database::requete($sql, $params)->fetchColumn();
    }

    private function compter(string $table, string $condition, array $params = []): int
    {
        return (int) $this->valeur("SELECT COUNT(*) FROM $table WHERE $condition", $params);
    }

    private function rejets(): int
    {
        return (int) $this->valeur('SELECT nb_signalements_rejetes FROM utilisateurs WHERE telephone = ?', [self::ANGE]);
    }
}
