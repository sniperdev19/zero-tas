<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Core\Database;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\PhotoService;
use PHPUnit\Framework\TestCase;

/** Criteres de sortie de la phase 2. Base annulee et photos supprimees apres chaque test. */
final class HabitantTest extends TestCase
{
    private const ANGE = '+2250700000005';
    private const MARIAM = '+2250700000006';

    private Kernel $kernel;
    private array $temporaires = [];

    protected function setUp(): void
    {
        $router = new Router();
        (require BASE_PATH . '/config/routes.php')($router);
        $this->kernel = new Kernel($router);
        Database::pdo()->beginTransaction();
        // Les signalements et envois reels ne doivent pas fausser les comptes (annule au rollback).
        Database::requete('DELETE FROM tournee_etapes');
        Database::requete('DELETE FROM signalements');
        Database::requete('DELETE FROM codes_otp');
    }

    protected function tearDown(): void
    {
        // Les photos des signalements existants sont hors de la liste : seules celles du test sont supprimees.
        foreach (Database::requete('SELECT chemin FROM signalement_photos')->fetchAll(\PDO::FETCH_COLUMN) as $chemin) {
            (new PhotoService())->supprimer($chemin);
        }
        Database::pdo()->rollBack();
        array_map('unlink', array_filter($this->temporaires, 'is_file'));
    }

    private function appeler(
        string $methode,
        string $chemin,
        ?string $jeton = null,
        array $post = [],
        array $query = [],
        array $fichiers = []
    ): Response {
        static $n = 0;
        $entetes = $jeton === null ? [] : ['authorization' => 'Bearer ' . $jeton];
        $ip = 'hab-' . getmypid() . '-' . time() . '-' . ++$n;

        return $this->kernel->traiter(new Request($methode, $chemin, $post, $query, $entetes, $ip, '', $fichiers));
    }

    private function data(Response $r): mixed
    {
        return json_decode($r->corps, true)['data'];
    }

    private function jeton(string $telephone): string
    {
        $jeton = bin2hex(random_bytes(32));
        Database::requete(
            'INSERT INTO jetons_api (utilisateur_id, jeton_hash, expire_le)
             SELECT id, ?, ? FROM utilisateurs WHERE telephone = ?',
            [hash('sha256', $jeton), gmdate('Y-m-d H:i:s', time() + 3600), $telephone]
        );

        return $jeton;
    }

    /** JPEG de 200x100 portant un segment EXIF (orientation « tourner de 90° »). */
    private function photoAvecExif(): string
    {
        $image = imagecreatetruecolor(200, 100);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x0112, 3, 1, 6) . pack('V', 0);
        $exif = "Exif\0\0" . $tiff . 'MARQUEUR-GPS';
        $chemin = tempnam(sys_get_temp_dir(), 'zt');
        file_put_contents($chemin, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));

        return $this->temporaires[] = $chemin;
    }

    private function signaler(string $jeton, float $lat = 6.8275, float $lng = -5.2655, ?string $photo = null): Response
    {
        $type = Database::requete("SELECT id FROM types_dechets WHERE code = 'caniveau'")->fetchColumn();

        return $this->appeler(
            'POST',
            '/api/v1/signalements',
            $jeton,
            ['latitude' => (string) $lat, 'longitude' => (string) $lng, 'type_dechet_id' => (string) $type, 'taille' => 'gros'],
            fichiers: ['photo' => $photo ?? $this->photoAvecExif()]
        );
    }

    public function testCreationReferenceQuartierScore(): void
    {
        $reponse = $this->signaler($this->jeton(self::ANGE));

        self::assertSame(201, $reponse->statut, $reponse->corps);
        $s = $this->data($reponse);
        self::assertMatchesRegularExpression('/^SIG-\d{4}-\d{5}$/D', $s['reference']);
        self::assertSame('en_attente', $s['statut']);
        self::assertSame('Dioulakro', $s['quartier']);
        $ligne = Database::requete('SELECT score_priorite FROM signalements WHERE id = ?', [$s['id']])->fetchColumn();
        self::assertSame(35, (int) $ligne);
        foreach (['historique_statuts', 'journal_audit', 'notifications'] as $table) {
            $colonne = $table === 'journal_audit' ? 'entite_id' : 'signalement_id';
            // Notifications : une au superviseur, une a l'habitant (« Signalement envoye »).
            $attendu = $table === 'notifications' ? 2 : 1;
            self::assertSame($attendu, (int) Database::requete("SELECT COUNT(*) FROM $table WHERE $colonne = ?", [$s['id']])->fetchColumn(), $table);
        }

        $suivant = $this->data($this->signaler($this->jeton(self::ANGE)));
        self::assertSame((int) substr($s['reference'], -5) + 1, (int) substr($suivant['reference'], -5));
    }

    public function testPhotoSansExifHorsDePublicEtRedressee(): void
    {
        $source = $this->photoAvecExif();
        self::assertStringContainsString('MARQUEUR-GPS', file_get_contents($source));
        $s = $this->data($this->signaler($this->jeton(self::ANGE), photo: $source));

        $chemin = (new PhotoService())->absolu(Database::requete(
            'SELECT chemin FROM signalement_photos WHERE signalement_id = ?',
            [$s['id']]
        )->fetchColumn());

        self::assertFileExists($chemin);
        self::assertStringNotContainsString(DIRECTORY_SEPARATOR . 'public', realpath($chemin));
        self::assertStringNotContainsString('Exif', file_get_contents($chemin));
        self::assertStringNotContainsString('MARQUEUR-GPS', file_get_contents($chemin));
        self::assertSame([100, 200], array_slice(getimagesize($chemin), 0, 2));
    }

    public function testFichierQuiNestPasUneImageRefuse(): void
    {
        $faux = tempnam(sys_get_temp_dir(), 'zt');
        file_put_contents($faux, '<?php echo 1;');
        $this->temporaires[] = $faux;
        $reponse = $this->signaler($this->jeton(self::ANGE), photo: $faux);

        self::assertSame(422, $reponse->statut);
        self::assertArrayHasKey('photo', json_decode($reponse->corps, true)['erreur']['champs']);
    }

    public function testChampsObligatoires(): void
    {
        $reponse = $this->appeler('POST', '/api/v1/signalements', $this->jeton(self::ANGE));
        $champs = json_decode($reponse->corps, true)['erreur']['champs'];

        self::assertSame(422, $reponse->statut);
        self::assertSame(['latitude', 'longitude', 'type_dechet_id', 'taille', 'photo'], array_keys($champs));
    }

    public function testDoublon(): void
    {
        $id = $this->data($this->signaler($this->jeton(self::ANGE), 6.8300, -5.2700))['id'];
        $mariam = $this->jeton(self::MARIAM);
        $verifier = fn (float $lat, float $lng): array => $this->data($this->appeler(
            'POST',
            '/api/v1/signalements/verifier-doublon',
            $mariam,
            ['latitude' => (string) $lat, 'longitude' => (string) $lng]
        ));

        $proche = $verifier(6.83015, -5.27015);
        self::assertSame('Dioulakro', $proche['quartier']['nom']);
        self::assertSame($id, $proche['doublons'][0]['id']);
        self::assertSame(24, $proche['doublons'][0]['distance_m']);
        self::assertFalse($proche['doublons'][0]['a_photo'], 'Photo non moderee non exposee.');
        self::assertSame([], $verifier(6.8305, -5.2700)['doublons'], 'Au-dela de 30 m.');

        Database::requete('UPDATE signalements SET cree_le = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 8 * 86400), $id]);
        self::assertSame([], $verifier(6.83015, -5.27015)['doublons'], 'Trop ancien.');
        Database::requete("UPDATE signalements SET cree_le = ?, statut = 'ramasse' WHERE id = ?", [gmdate('Y-m-d H:i:s'), $id]);
        self::assertSame([], $verifier(6.83015, -5.27015)['doublons'], 'Deja ramasse.');
    }

    public function testSixiemeSignalementDuJourRefuse(): void
    {
        $jeton = $this->jeton(self::ANGE);
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(201, $this->signaler($jeton)->statut);
        }
        $reponse = $this->signaler($jeton);

        self::assertSame(409, $reponse->statut);
        self::assertSame('regle_metier', json_decode($reponse->corps, true)['erreur']['code']);
    }

    public function testUnAutreHabitantRecoit404(): void
    {
        $ange = $this->jeton(self::ANGE);
        $mariam = $this->jeton(self::MARIAM);
        $id = $this->data($this->signaler($ange))['id'];

        self::assertSame(200, $this->appeler('GET', "/api/v1/signalements/$id", $ange)->statut);
        self::assertSame(404, $this->appeler('GET', "/api/v1/signalements/$id", $mariam)->statut);
        self::assertSame(404, $this->appeler('GET', "/api/v1/signalements/$id/photo", $mariam)->statut);
        self::assertSame('image/jpeg', $this->appeler('GET', "/api/v1/signalements/$id/photo", $ange)->entetes['Content-Type']);
        self::assertSame(0, $this->data($this->appeler('GET', '/api/v1/signalements/miens', $mariam))['totaux']['total']);

        $proches = $this->appeler('GET', '/api/v1/signalements/proches', $mariam, query: ['lat' => '6.8275', 'lng' => '-5.2655']);
        self::assertSame($id, $this->data($proches)[0]['id']);
        self::assertStringNotContainsString('Kouassi', $proches->corps);
        self::assertStringNotContainsString(self::ANGE, $proches->corps);
        self::assertArrayNotHasKey('habitant_id', $this->data($proches)[0]);
    }

    public function testConfirmationUneSeuleFoisEtScore(): void
    {
        $ange = $this->jeton(self::ANGE);
        $mariam = $this->jeton(self::MARIAM);
        $id = $this->data($this->signaler($ange))['id'];

        self::assertSame(409, $this->appeler('POST', "/api/v1/signalements/$id/confirmer", $ange)->statut);
        self::assertSame(1, $this->data($this->appeler('POST', "/api/v1/signalements/$id/confirmer", $mariam))['nb_confirmations']);
        self::assertSame(409, $this->appeler('POST', "/api/v1/signalements/$id/confirmer", $mariam)->statut);
        self::assertSame(45, (int) Database::requete('SELECT score_priorite FROM signalements WHERE id = ?', [$id])->fetchColumn());

        $notifications = $this->data($this->appeler('GET', '/api/v1/notifications', $ange));
        self::assertSame('Un voisin confirme', $notifications[0]['titre']);
        self::assertStringNotContainsString('Bamba', $notifications[0]['message']);
        $nid = $notifications[0]['id'];
        self::assertSame(404, $this->appeler('POST', "/api/v1/notifications/$nid/lu", $mariam)->statut);
        self::assertSame(200, $this->appeler('POST', "/api/v1/notifications/$nid/lu", $ange)->statut);
    }

    public function testInscriptionParSmsPuisDeconnexion(): void
    {
        $numero = ['telephone' => '05 99 00 11 22', 'consentement' => '1'];
        self::assertSame(422, $this->appeler('POST', '/api/v1/auth/code', post: ['telephone' => '0599001122'])->statut);
        self::assertSame(200, $this->appeler('POST', '/api/v1/auth/code', post: $numero)->statut);
        preg_match_all('/code est (\d{6})/', (string) file_get_contents(BASE_PATH . '/storage/logs/sms.log'), $m);
        $code = end($m[1]);

        $faux = $this->appeler('POST', '/api/v1/auth/verifier', post: $numero + ['code' => $code === '000000' ? '111111' : '000000']);
        self::assertSame(422, $faux->statut);
        $session = $this->data($this->appeler('POST', '/api/v1/auth/verifier', post: $numero + ['code' => $code]));

        self::assertSame('habitant', $session['utilisateur']['role']);
        self::assertSame('+2250599001122', $session['utilisateur']['telephone']);
        self::assertSame(422, $this->appeler('POST', '/api/v1/auth/verifier', post: $numero + ['code' => $code])->statut, 'Code a usage unique.');
        $moi = $this->appeler('PATCH', '/api/v1/moi', $session['jeton'], ['nom' => 'Test', 'prenoms' => 'Essai', 'role_id' => '4']);
        self::assertSame('Test', $this->data($moi)['nom']);
        self::assertSame('habitant', $this->data($moi)['role']);
        self::assertStringNotContainsString('mot_de_passe', $moi->corps);

        self::assertSame(200, $this->appeler('POST', '/api/v1/auth/deconnexion', $session['jeton'])->statut);
        self::assertSame(401, $this->appeler('GET', '/api/v1/moi', $session['jeton'])->statut);
    }

    public function testUnAgentNePeutPasSeConnecterParSms(): void
    {
        $numero = ['telephone' => '+2250700000003', 'consentement' => '1'];
        self::assertSame(200, $this->appeler('POST', '/api/v1/auth/code', post: $numero)->statut);

        self::assertSame(0, (int) Database::requete('SELECT COUNT(*) FROM codes_otp')->fetchColumn());
        self::assertSame(403, $this->appeler('GET', '/api/v1/signalements/miens', $this->jeton('+2250700000003'))->statut);
    }
}
