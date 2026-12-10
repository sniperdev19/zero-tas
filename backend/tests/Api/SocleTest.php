<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Core\Database;
use App\Core\ErrorHandler;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use PHPUnit\Framework\TestCase;

/** Criteres de sortie de la phase 1. Les ecritures en base sont annulees apres chaque test. */
final class SocleTest extends TestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        $_SESSION = [];
        $router = new Router();
        (require BASE_PATH . '/config/routes.php')($router);
        $this->kernel = new Kernel($router);
        Database::pdo()->beginTransaction();
    }

    protected function tearDown(): void
    {
        Database::pdo()->rollBack();
    }

    /** Une IP differente par appel pour ne pas declencher la limite de debit. */
    private function appeler(string $methode, string $chemin, array $post = [], array $entetes = []): Response
    {
        static $n = 0;
        $ip = 'test-' . getmypid() . '-' . time() . '-' . ++$n;

        return $this->kernel->traiter(new Request($methode, $chemin, $post, [], $entetes, $ip));
    }

    private function creerJeton(string $telephone): string
    {
        $jeton = bin2hex(random_bytes(32));
        Database::requete(
            'INSERT INTO jetons_api (utilisateur_id, jeton_hash, expire_le)
             SELECT id, ?, ? FROM utilisateurs WHERE telephone = ?',
            [hash('sha256', $jeton), gmdate('Y-m-d H:i:s', time() + 3600), $telephone]
        );

        return $jeton;
    }

    private function preparerSuperviseur(): void
    {
        Database::requete(
            "UPDATE utilisateurs SET mot_de_passe = ?, echecs_connexion = 0, verrouille_jusqua = NULL
             WHERE email = 'superviseur@zerotas.ci'",
            [password_hash('un-mot-de-passe-de-test', PASSWORD_ARGON2ID)]
        );
        // Les envois reels precedents ne doivent pas bloquer le test (annule au rollback).
        Database::requete("DELETE FROM codes_otp WHERE telephone = '+2250700000002'");
        $this->appeler('GET', '/connexion');
    }

    private function saisirMotDePasse(string $motDePasse): Response
    {
        return $this->appeler('POST', '/connexion', [
            '_csrf' => $_SESSION['csrf'],
            'email' => 'superviseur@zerotas.ci',
            'mot_de_passe' => $motDePasse,
        ]);
    }

    public function testSansJeton401Json(): void
    {
        $reponse = $this->appeler('GET', '/api/v1/referentiels');

        self::assertSame(401, $reponse->statut);
        self::assertSame('non_authentifie', json_decode($reponse->corps, true)['erreur']['code']);
    }

    public function testJetonInconnu401(): void
    {
        $reponse = $this->appeler('GET', '/api/v1/referentiels', entetes: ['authorization' => 'Bearer inconnu']);

        self::assertSame(401, $reponse->statut);
    }

    public function testReferentielsAvecJeton(): void
    {
        $jeton = $this->creerJeton('+2250700000005');
        $reponse = $this->appeler('GET', '/api/v1/referentiels', entetes: ['authorization' => 'Bearer ' . $jeton]);
        $data = json_decode($reponse->corps, true)['data'];

        self::assertSame(200, $reponse->statut);
        self::assertCount(6, $data['types_dechets']);
        self::assertCount(8, $data['quartiers']);
        self::assertSame(30, $data['parametres']['rayon_doublon_m']);
    }

    public function testJetonDunSuperviseurRefuseSurMobile(): void
    {
        $jeton = $this->creerJeton('+2250700000002');
        $reponse = $this->appeler('GET', '/api/v1/referentiels', entetes: ['authorization' => 'Bearer ' . $jeton]);

        self::assertSame(401, $reponse->statut);
    }

    public function testRouteInconnue404Json(): void
    {
        self::assertSame(404, $this->appeler('GET', '/api/v1/rien')->statut);
    }

    public function testPostWebSansCsrfRefuse(): void
    {
        $reponse = $this->appeler('POST', '/connexion', ['email' => 'admin@zerotas.ci', 'mot_de_passe' => 'x']);

        self::assertSame(403, $reponse->statut);
    }

    public function testBackOfficeSansSessionRedirige(): void
    {
        $reponse = $this->appeler('GET', '/');

        self::assertSame(302, $reponse->statut);
        self::assertSame('/connexion', $reponse->entetes['Location']);
    }

    public function testErreurSansDetail(): void
    {
        $_ENV['APP_DEBUG'] = 'false';
        foreach ([true, false] as $api) {
            $reponse = ErrorHandler::reponse(new \RuntimeException('SECRET-INTERNE'), $api);

            self::assertSame(500, $reponse->statut);
            self::assertStringNotContainsString('SECRET-INTERNE', $reponse->corps);
        }
    }

    public function testConnexionWebCompleteAvecCodeSms(): void
    {
        $this->preparerSuperviseur();

        $etape1 = $this->saisirMotDePasse('un-mot-de-passe-de-test');
        self::assertSame('/connexion/code', $etape1->entetes['Location'] ?? null);
        self::assertSame(302, $this->appeler('GET', '/')->statut, 'Le mot de passe seul ne suffit pas.');

        preg_match_all('/code est (\d{6})/', (string) file_get_contents(BASE_PATH . '/storage/logs/sms.log'), $m);
        $code = end($m[1]);
        $this->appeler('GET', '/connexion/code');

        $faux = $this->appeler('POST', '/connexion/code', [
            '_csrf' => $_SESSION['csrf'],
            'code' => $code === '000000' ? '111111' : '000000',
        ]);
        self::assertSame(422, $faux->statut);

        $etape2 = $this->appeler('POST', '/connexion/code', ['_csrf' => $_SESSION['csrf'], 'code' => $code]);
        self::assertSame('/', $etape2->entetes['Location'] ?? null);
        self::assertSame(200, $this->appeler('GET', '/')->statut);
    }

    public function testVerrouillageApresCinqEchecs(): void
    {
        $this->preparerSuperviseur();

        for ($i = 0; $i < 5; $i++) {
            self::assertSame(422, $this->saisirMotDePasse('mauvais')->statut);
        }
        $reponse = $this->saisirMotDePasse('un-mot-de-passe-de-test');

        self::assertSame(422, $reponse->statut);
        self::assertStringContainsString('Identifiants incorrects', $reponse->corps);
    }
}
