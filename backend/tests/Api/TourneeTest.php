<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Core\Database;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Models\JetonApi;
use App\Models\Signalement;
use PHPUnit\Framework\TestCase;

/** Criteres de sortie de la phase 4. Tout est annule apres chaque test. */
final class TourneeTest extends TestCase
{
    private const ADMIN = '+2250700000001';
    private const SUPERVISEUR = '+2250700000002';
    private const IBRAHIM = '+2250700000003';
    private const YAO = '+2250700000004';
    private const ANGE = '+2250700000005';
    private const NORD = 1;
    private const SUD = 2;

    /** memoire.md §6.2 */
    private const POINTS = [
        46 => [6.8290, -5.2690],
        44 => [6.8350, -5.2610],
        47 => [6.8330, -5.2840],
        45 => [6.8240, -5.2570],
        53 => [6.8275, -5.2655],
    ];

    private Kernel $kernel;
    private array $temporaires = [];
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
        Database::requete("UPDATE utilisateurs SET statut = 'actif', doit_changer_mot_de_passe = 0,
            echecs_connexion = 0, verrouille_jusqua = NULL");
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $photos = Database::requete('SELECT chemin FROM signalement_photos')->fetchAll(\PDO::FETCH_COLUMN);
        Database::pdo()->rollBack();
        $_SESSION = [];
        foreach ($photos as $chemin) {
            $this->temporaires[] = BASE_PATH . '/storage/photos/' . $chemin;
        }
        array_map('unlink', array_filter($this->temporaires, 'is_file'));
    }

    // --- Criteres de sortie ---

    public function testOrdreEtDistanceDeLaMemoire(): void
    {
        $ids = $this->pointsDeControle();
        $this->connecter(self::SUPERVISEUR);

        $reponse = $this->creer(self::NORD, array_values($ids), 'planifier');

        self::assertSame(302, $reponse->statut, $reponse->corps);
        $tournee = $this->derniere();
        self::assertSame('planifiee', $tournee['statut']);
        self::assertSame('10.75', $tournee['distance_km']);
        self::assertSame('6.819000', $tournee['depart_lat']);
        $ordre = array_map('intval', Database::requete(
            'SELECT signalement_id FROM tournee_etapes WHERE tournee_id = ? ORDER BY ordre',
            [$tournee['id']]
        )->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame([$ids[45], $ids[44], $ids[53], $ids[46], $ids[47]], $ordre);
        self::assertSame(5, $this->compter('signalements', "statut = 'assigne'"));
        self::assertSame(1, $this->compter('journal_audit', "action = 'tournee.planifier' AND entite_id = ?", [$tournee['id']]));
    }

    public function testUnSignalementJamaisDansDeuxTourneesActives(): void
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);
        $this->creer(self::NORD, [$id], 'brouillon');
        $premiere = (int) $this->derniere()['id'];
        $this->creer(self::NORD, [$id], 'brouillon');
        $seconde = (int) $this->derniere()['id'];
        self::assertSame('valide', $this->statut($id));

        self::assertSame(302, $this->poster("/tournees/$premiere/planifier")->statut);
        $demain = gmdate('Y-m-d', time() + 86400);
        Database::requete('UPDATE tournees SET date_prevue = ? WHERE id = ?', [$demain, $seconde]);

        self::assertSame(409, $this->poster("/tournees/$seconde/planifier")->statut);
        self::assertSame('brouillon', $this->valeur('SELECT statut FROM tournees WHERE id = ?', [$seconde]));
        // Une creation directe avec un tas deja assigne n'ecrit rien.
        self::assertSame(422, $this->creer(self::NORD, [$id], 'planifier', $demain)->statut);
        self::assertSame(2, $this->compter('tournees'));
    }

    public function testUneSeuleTourneeParEquipeEtParJour(): void
    {
        $a = $this->signalement();
        $b = $this->signalement();
        $this->connecter(self::SUPERVISEUR);
        $this->creer(self::NORD, [$a], 'planifier');

        $reponse = $this->creer(self::NORD, [$b], 'planifier');

        self::assertSame(409, $reponse->statut);
        self::assertSame('valide', $this->statut($b));
        self::assertSame(1, $this->compter('tournees'));
    }

    public function testFaitSansPhotoRefuse(): void
    {
        [$id, $tournee, $etape] = $this->tourneeEnCours();
        $jeton = $this->jeton(self::IBRAHIM);

        $reponse = $this->api('POST', "/api/v1/agent/etapes/$etape/fait", $jeton);

        self::assertSame(422, $reponse->statut);
        self::assertSame('assigne', $this->statut($id));
        self::assertSame('a_faire', $this->valeur('SELECT statut FROM tournee_etapes WHERE id = ?', [$etape]));
        self::assertSame(0, $this->compter('signalement_photos', "type_photo = 'apres'"));
    }

    public function testRamassageAvecPhotoEtRenvoi(): void
    {
        [$id, $tournee, $etape] = $this->tourneeEnCours();
        $jeton = $this->jeton(self::IBRAHIM);
        $envoi = fn (): Response => $this->api(
            'POST',
            "/api/v1/agent/etapes/$etape/fait",
            $jeton,
            ['remarque' => 'Reste des gravats'],
            ['photo' => $this->photo()]
        );

        self::assertSame(200, $envoi()->statut);
        // La reponse s'est perdue : le telephone renvoie, rien ne change.
        self::assertSame(200, $envoi()->statut);

        self::assertSame('ramasse', $this->statut($id));
        self::assertNotNull($this->valeur('SELECT ramasse_le FROM signalements WHERE id = ?', [$id]));
        self::assertSame(1, $this->compter('signalement_photos', "type_photo = 'apres'"));
        self::assertSame(1, $this->compter('notifications', "titre = 'Tas ramassé'"));
        self::assertSame('Reste des gravats', $this->valeur(
            "SELECT commentaire FROM historique_statuts WHERE signalement_id = ? AND nouveau_statut = 'ramasse'",
            [$id]
        ));
        self::assertSame(200, $this->api('GET', "/api/v1/agent/signalements/$id/photo", $jeton, [], [], ['type' => 'apres'])->statut);
    }

    public function testAgentNeVoitQueSonEquipe(): void
    {
        [$id, $tournee, $etape] = $this->tourneeEnCours();
        $yao = $this->jeton(self::YAO);

        $reponse = $this->api('GET', '/api/v1/agent/tournee-du-jour', $yao);
        self::assertNull(json_decode($reponse->corps, true)['data']['tournee']);

        self::assertSame(404, $this->api('POST', "/api/v1/agent/tournees/$tournee/demarrer", $yao)->statut);
        self::assertSame(404, $this->api('POST', "/api/v1/agent/tournees/$tournee/terminer", $yao)->statut);
        self::assertSame(404, $this->api('POST', "/api/v1/agent/etapes/$etape/impossible", $yao, ['motif' => 'x'])->statut);
        self::assertSame(404, $this->api('POST', "/api/v1/agent/etapes/$etape/fait", $yao, [], ['photo' => $this->photo()])->statut);
        self::assertSame(404, $this->api('GET', "/api/v1/agent/signalements/$id/photo", $yao)->statut);
        self::assertSame('assigne', $this->statut($id));

        $ibrahim = json_decode($this->api('GET', '/api/v1/agent/tournee-du-jour', $this->jeton(self::IBRAHIM))->corps, true)['data'];
        self::assertSame($tournee, $ibrahim['tournee']['id']);
        self::assertSame($etape, $ibrahim['tournee']['etapes'][0]['id']);
        self::assertStringNotContainsString('Kouassi', json_encode($ibrahim));
    }

    public function testBrouillonInvisiblePourLAgent(): void
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);
        $this->creer(self::NORD, [$id], 'brouillon');
        $tournee = (int) $this->derniere()['id'];
        $jeton = $this->jeton(self::IBRAHIM);

        self::assertNull(json_decode($this->api('GET', '/api/v1/agent/tournee-du-jour', $jeton)->corps, true)['data']['tournee']);
        self::assertSame(404, $this->api('POST', "/api/v1/agent/tournees/$tournee/demarrer", $jeton)->statut);
    }

    // --- Aucun signalement ne reste « assigné » sans tournee ---

    public function testImpossiblePuisRevalider(): void
    {
        [$id, $tournee, $etape] = $this->tourneeEnCours();
        $jeton = $this->jeton(self::IBRAHIM);

        self::assertSame(422, $this->api('POST', "/api/v1/agent/etapes/$etape/impossible", $jeton, ['motif' => ' '])->statut);
        self::assertSame(200, $this->api('POST', "/api/v1/agent/etapes/$etape/impossible", $jeton, ['motif' => 'Accès bloqué'])->statut);
        self::assertSame(200, $this->api('POST', "/api/v1/agent/etapes/$etape/impossible", $jeton, ['motif' => 'Accès bloqué'])->statut);
        self::assertSame('impossible', $this->statut($id));
        self::assertSame(409, $this->api('POST', "/api/v1/agent/etapes/$etape/fait", $jeton, [], ['photo' => $this->photo()])->statut);

        $this->connecter(self::SUPERVISEUR);
        self::assertSame(302, $this->poster("/signalements/$id/revalider")->statut);
        self::assertSame('valide', $this->statut($id));
        self::assertNull($this->valeur('SELECT motif_rejet FROM signalements WHERE id = ?', [$id]));
        self::assertSame(409, $this->poster("/signalements/$id/revalider")->statut);
    }

    public function testTerminerAvecDesEtapesRestantes(): void
    {
        [$id, $tournee, $etape] = $this->tourneeEnCours();
        $jeton = $this->jeton(self::IBRAHIM);

        self::assertSame(200, $this->api('POST', "/api/v1/agent/tournees/$tournee/terminer", $jeton)->statut);
        self::assertSame(200, $this->api('POST', "/api/v1/agent/tournees/$tournee/terminer", $jeton)->statut);

        self::assertSame('terminee', $this->valeur('SELECT statut FROM tournees WHERE id = ?', [$tournee]));
        self::assertSame('valide', $this->statut($id));
        self::assertSame(0, $this->compter('signalements', "statut = 'assigne'"));
    }

    public function testAnnulerRendLesSignalements(): void
    {
        [$id, $tournee, $etape] = $this->tourneeEnCours();
        $this->connecter(self::SUPERVISEUR);

        self::assertSame(302, $this->poster("/tournees/$tournee/annuler")->statut);

        self::assertSame('valide', $this->statut($id));
        self::assertSame('annulee', $this->valeur('SELECT statut FROM tournees WHERE id = ?', [$tournee]));
        $jeton = $this->jeton(self::IBRAHIM);
        self::assertSame(409, $this->api('POST', "/api/v1/agent/etapes/$etape/fait", $jeton, [], ['photo' => $this->photo()])->statut);
        self::assertSame(409, $this->poster("/tournees/$tournee/annuler")->statut);
    }

    // --- Droits ---

    public function testPorteeEtRolesWeb(): void
    {
        [$id, $tournee] = $this->tourneeEnCours();

        $this->connecter(self::ADMIN);
        self::assertSame(200, $this->aller("/tournees/$tournee")->statut);
        self::assertSame(403, $this->aller('/tournees/nouvelle')->statut);
        self::assertSame(403, $this->poster("/tournees/$tournee/annuler")->statut);

        Database::requete("INSERT INTO communes (nom) VALUES ('Commune de test')");
        $autre = (int) Database::pdo()->lastInsertId();
        Database::requete('UPDATE utilisateurs SET commune_id = ? WHERE telephone = ?', [$autre, self::SUPERVISEUR]);
        $this->connecter(self::SUPERVISEUR);
        self::assertSame(404, $this->aller("/tournees/$tournee")->statut);
        self::assertSame(404, $this->poster("/tournees/$tournee/annuler")->statut);
        self::assertSame(404, $this->poster('/equipes/' . self::NORD, ['nom' => 'X', 'capacite' => '5'])->statut);
        self::assertSame(404, $this->poster('/agents/' . $this->utilisateur(self::IBRAHIM) . '/statut', ['statut' => 'suspendu'])->statut);
        self::assertSame(422, $this->creer(self::NORD, [$id], 'planifier')->statut);
    }

    public function testAutreCommuneSurChaqueEcriture(): void
    {
        [$id, , $etape] = $this->tourneeEnCours();
        $this->api('POST', "/api/v1/agent/etapes/$etape/impossible", $this->jeton(self::IBRAHIM), ['motif' => 'Bloqué']);
        $autreTas = $this->signalement();
        $this->connecter(self::SUPERVISEUR);
        $this->creer(self::NORD, [$autreTas], 'brouillon');
        $brouillon = (int) $this->derniere()['id'];
        Database::requete("INSERT INTO communes (nom) VALUES ('Commune de test')");
        Database::requete('UPDATE utilisateurs SET commune_id = ? WHERE telephone = ?', [
            (int) Database::pdo()->lastInsertId(), self::SUPERVISEUR,
        ]);
        $agent = $this->utilisateur(self::IBRAHIM);

        self::assertSame(404, $this->poster("/tournees/$brouillon/planifier")->statut);
        self::assertSame(404, $this->poster("/signalements/$id/revalider")->statut);
        self::assertSame(404, $this->poster('/equipes/' . self::NORD . '/agents', [
            'nom' => 'X', 'prenoms' => 'Y', 'telephone' => '0799000002', 'mot_de_passe' => 'provisoire-2026',
        ])->statut);
        self::assertSame(404, $this->poster("/agents/$agent/mot-de-passe", ['mot_de_passe' => 'provisoire-2026'])->statut);
        self::assertSame('impossible', $this->statut($id));
    }

    public function testEchecsAgentNeVerrouillentPasLeSuperviseur(): void
    {
        for ($i = 0; $i < 6; $i++) {
            self::assertSame(422, $this->connexion(self::SUPERVISEUR, 'faux')->statut);
        }

        self::assertSame(0, (int) $this->valeur(
            'SELECT echecs_connexion FROM utilisateurs WHERE telephone = ?',
            [self::SUPERVISEUR]
        ));
    }

    public function testOngletReportes(): void
    {
        [$id, , $etape] = $this->tourneeEnCours();
        $this->api('POST', "/api/v1/agent/etapes/$etape/impossible", $this->jeton(self::IBRAHIM), ['motif' => 'Bloqué']);
        $reference = (string) $this->valeur('SELECT reference FROM signalements WHERE id = ?', [$id]);
        $this->connecter(self::SUPERVISEUR);

        self::assertStringContainsString($reference, $this->aller('/signalements', ['onglet' => 'impossible'])->corps);
    }

    public function testEcransAffichentEtEchappent(): void
    {
        [$id, $tournee] = $this->tourneeEnCours();
        $this->signalement(repere: '<script>alert(1)</script>');
        Database::requete("UPDATE equipes SET vehicule = '<script>alert(2)</script>' WHERE id = ?", [self::NORD]);
        $this->connecter(self::SUPERVISEUR);

        foreach (['/tournees', '/tournees/nouvelle', "/tournees/$tournee", '/equipes', "/signalements/$id"] as $chemin) {
            $reponse = $this->aller($chemin);
            self::assertSame(200, $reponse->statut, $chemin);
            self::assertStringNotContainsString('<script>alert', $reponse->corps, $chemin);
            self::assertStringNotContainsString(' style="', $reponse->corps, $chemin);
        }
        self::assertStringContainsString('data-carte="tournee"', $this->aller('/tournees/nouvelle')->corps);
    }

    // --- Comptes agents ---

    public function testAgentAjouteDoitChangerSonMotDePasse(): void
    {
        $this->connecter(self::SUPERVISEUR);
        $agent = ['nom' => 'Koné', 'prenoms' => 'Awa', 'telephone' => '07 99 00 00 01', 'mot_de_passe' => 'provisoire-2026'];
        self::assertSame(422, $this->poster('/equipes/' . self::SUD . '/agents', ['mot_de_passe' => 'court'] + $agent)->statut);
        self::assertSame(302, $this->poster('/equipes/' . self::SUD . '/agents', $agent)->statut);
        self::assertSame(422, $this->poster('/equipes/' . self::SUD . '/agents', $agent)->statut);
        $_SESSION = [];

        $session = $this->connexion('0799000001', 'provisoire-2026');
        self::assertSame(200, $session->statut);
        $data = json_decode($session->corps, true)['data'];
        self::assertTrue($data['utilisateur']['changement_requis']);
        self::assertSame(403, $this->api('GET', '/api/v1/agent/tournee-du-jour', $data['jeton'])->statut);

        $change = $this->api('POST', '/api/v1/auth/mot-de-passe', $data['jeton'], ['actuel' => 'provisoire-2026', 'nouveau' => 'mon-secret-2026']);
        self::assertSame(200, $change->statut, $change->corps);
        $nouveau = json_decode($change->corps, true)['data']['jeton'];
        self::assertSame(401, $this->api('GET', '/api/v1/moi', $data['jeton'])->statut);
        self::assertSame(200, $this->api('GET', '/api/v1/agent/tournee-du-jour', $nouveau)->statut);
        self::assertSame(200, $this->api('GET', '/api/v1/agent/bilan', $nouveau)->statut);
    }

    public function testConnexionAgentRefusesEtVerrou(): void
    {
        $hache = password_hash('mot-de-passe-agent', PASSWORD_ARGON2ID);
        Database::requete('UPDATE utilisateurs SET mot_de_passe = ? WHERE telephone IN (?, ?)', [$hache, self::IBRAHIM, self::SUPERVISEUR]);

        self::assertSame(422, $this->connexion(self::SUPERVISEUR, 'mot-de-passe-agent')->statut);
        self::assertSame(422, $this->connexion(self::ANGE, 'mot-de-passe-agent')->statut);
        self::assertSame(200, $this->connexion(self::IBRAHIM, 'mot-de-passe-agent')->statut);
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(422, $this->connexion(self::IBRAHIM, 'faux')->statut);
        }
        self::assertSame(422, $this->connexion(self::IBRAHIM, 'mot-de-passe-agent')->statut);
    }

    public function testHabitantRefuseSurLesRoutesAgent(): void
    {
        $jeton = $this->jeton(self::ANGE);

        self::assertSame(403, $this->api('GET', '/api/v1/agent/tournee-du-jour', $jeton)->statut);
        self::assertSame(401, $this->api('GET', '/api/v1/agent/tournee-du-jour', 'inconnu')->statut);
    }

    // --- Outils ---

    /** @return array{0: int, 1: int, 2: int} signalement, tournee, etape */
    private function tourneeEnCours(): array
    {
        $id = $this->signalement();
        $this->connecter(self::SUPERVISEUR);
        $this->creer(self::NORD, [$id], 'planifier');
        $tournee = (int) $this->derniere()['id'];
        $_SESSION = [];
        self::assertSame(200, $this->api('POST', "/api/v1/agent/tournees/$tournee/demarrer", $this->jeton(self::IBRAHIM))->statut);
        $etape = (int) $this->valeur('SELECT id FROM tournee_etapes WHERE tournee_id = ?', [$tournee]);

        return [$id, $tournee, $etape];
    }

    /** @return array<int, int> numero de la memoire => identifiant */
    private function pointsDeControle(): array
    {
        $ids = [];
        foreach (self::POINTS as $numero => [$lat, $lng]) {
            $ids[$numero] = $this->signalement(lat: $lat, lng: $lng);
        }

        return $ids;
    }

    private function signalement(float $lat = 6.825, float $lng = -5.27, ?string $repere = null): int
    {
        $quartier = (int) $this->valeur('SELECT MIN(quartier_id) FROM equipe_quartiers WHERE equipe_id = ?', [self::NORD]);
        $id = Signalement::inserer([
            'reference' => sprintf('SIG-TEST-%05d', ++$this->numero),
            'habitant_id' => $this->utilisateur(self::ANGE),
            'quartier_id' => $quartier,
            'type_dechet_id' => 1,
            'latitude' => $lat,
            'longitude' => $lng,
            'precision_m' => 5,
            'repere' => $repere,
            'commentaire' => null,
            'taille' => 'moyen',
            'score_priorite' => 20,
            'cree_le' => gmdate('Y-m-d H:i:s'),
        ]);
        Database::requete("UPDATE signalements SET statut = 'valide' WHERE id = ?", [$id]);

        return $id;
    }

    private function creer(int $equipe, array $ids, string $action, ?string $date = null): Response
    {
        return $this->poster('/tournees/nouvelle', [
            'equipe' => (string) $equipe,
            'date' => $date ?? gmdate('Y-m-d'),
            'signalements' => array_map('strval', $ids),
            'action' => $action,
        ]);
    }

    private function derniere(): array
    {
        return Database::requete('SELECT * FROM tournees ORDER BY id DESC LIMIT 1')->fetch();
    }

    private function utilisateur(string $telephone): int
    {
        return (int) $this->valeur('SELECT id FROM utilisateurs WHERE telephone = ?', [$telephone]);
    }

    private function jeton(string $telephone): string
    {
        return JetonApi::creer($this->utilisateur($telephone), 'tests');
    }

    private function connexion(string $telephone, string $motDePasse): Response
    {
        return $this->api('POST', '/api/v1/auth/connexion', null, ['telephone' => $telephone, 'mot_de_passe' => $motDePasse]);
    }

    private function photo(): string
    {
        $fichier = tempnam(sys_get_temp_dir(), 'zt');
        $image = imagecreatetruecolor(40, 30);
        imagejpeg($image, $fichier);
        $this->temporaires[] = $fichier;

        return $fichier;
    }

    private function api(
        string $methode,
        string $chemin,
        ?string $jeton,
        array $post = [],
        array $fichiers = [],
        array $query = []
    ): Response {
        return $this->kernel->traiter(new Request(
            $methode,
            $chemin,
            $post,
            $query,
            $jeton === null ? [] : ['authorization' => "Bearer $jeton"],
            $this->ip(),
            '',
            $fichiers
        ));
    }

    private function connecter(string $telephone): void
    {
        $_SESSION = ['utilisateur_id' => $this->utilisateur($telephone), 'csrf' => 'jeton-csrf'];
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

    private function statut(int $signalement): string
    {
        return (string) $this->valeur('SELECT statut FROM signalements WHERE id = ?', [$signalement]);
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
