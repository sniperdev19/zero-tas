<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->get('/signalements', ['C', 'index']);
        $this->router->get('/signalements/{id}', ['C', 'voir'], ['auth.web']);
        $this->router->post('/signalements/{id}/valider', ['C', 'valider']);
        $this->router->get('/export.csv', ['C', 'export']);
    }

    public function testRouteSimple(): void
    {
        self::assertSame(['C', 'index'], $this->router->trouver('GET', '/signalements')['action']);
    }

    public function testParametreEtFiltres(): void
    {
        $route = $this->router->trouver('GET', '/signalements/58');

        self::assertSame(['id' => '58'], $route['params']);
        self::assertSame(['auth.web'], $route['filtres']);
    }

    public function testRoutesInconnues(): void
    {
        self::assertNull($this->router->trouver('GET', '/signalements/abc'));
        self::assertNull($this->router->trouver('GET', '/signalements/58/valider'));
        self::assertNull($this->router->trouver('POST', '/signalements'));
        self::assertNull($this->router->trouver('GET', '/exportXcsv'));
        self::assertNull($this->router->trouver('GET', "/signalements\n"));
    }

    public function testHeadSuitGet(): void
    {
        self::assertNotNull($this->router->trouver('HEAD', '/signalements'));
    }
}
