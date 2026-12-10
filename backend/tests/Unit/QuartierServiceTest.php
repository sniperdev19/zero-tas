<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Geo;
use App\Services\QuartierService;
use PHPUnit\Framework\TestCase;

final class QuartierServiceTest extends TestCase
{
    private function quartier(string $nom, float $lat, float $lng, ?array $anneau = null): array
    {
        return [
            'nom' => $nom, 'centre_lat' => $lat, 'centre_lng' => $lng,
            'contour_geojson' => $anneau === null ? null : json_encode(['type' => 'Polygon', 'coordinates' => [$anneau]]),
        ];
    }

    public function testCentreLePlusProcheEtHorsZone(): void
    {
        $quartiers = [$this->quartier('Dioulakro', 6.8290, -5.2690), $this->quartier('Habitat', 6.8210, -5.2760)];

        self::assertSame('Dioulakro', (new QuartierService())->trouver(6.8275, -5.2655, $quartiers)['nom']);
        self::assertNull((new QuartierService())->trouver(6.9000, -5.2690, $quartiers));
    }

    public function testContourPrioritaireEnOrdreLongitudeLatitude(): void
    {
        $carre = [[-5.28, 6.82], [-5.26, 6.82], [-5.26, 6.84], [-5.28, 6.84], [-5.28, 6.82]];
        $quartiers = [$this->quartier('Voisin', 6.8301, -5.2701), $this->quartier('Contour', 6.5, -5.5, $carre)];

        self::assertSame('Contour', (new QuartierService())->trouver(6.8300, -5.2700, $quartiers)['nom']);
        self::assertSame('Voisin', (new QuartierService())->trouver(6.8410, -5.2700, $quartiers)['nom']);
    }

    public function testDistanceDeControle(): void
    {
        self::assertEqualsWithDelta(23.5, Geo::distance(6.8300, -5.2700, 6.83015, -5.27015), 0.1);
    }
}
