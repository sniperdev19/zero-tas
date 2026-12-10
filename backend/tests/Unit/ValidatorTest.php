<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testDonneesValides(): void
    {
        $erreurs = Validator::verifier(
            ['email' => 'a@b.ci', 'tel' => '+2250700000005', 'lat' => '6.8290', 'taille' => 'gros', 'code' => '004821'],
            [
                'email' => 'requis|email|max:150',
                'tel' => 'requis|telephone',
                'lat' => 'requis|nombre|entre:-90,90',
                'taille' => 'dans:petit,moyen,gros',
                'code' => 'requis|chiffres:6',
                'repere' => 'max:150',
            ]
        );

        self::assertSame([], $erreurs);
    }

    public function testDonneesInvalides(): void
    {
        $erreurs = Validator::verifier(
            ['email' => 'abc', 'tel' => '0700000005', 'lat' => '91', 'taille' => 'enorme', 'code' => '12a456', 'texte' => 'abcdef'],
            [
                'email' => 'email',
                'tel' => 'telephone',
                'lat' => 'nombre|entre:-90,90',
                'taille' => 'dans:petit,moyen,gros',
                'code' => 'chiffres:6',
                'texte' => 'max:5',
                'absent' => 'requis',
            ]
        );

        self::assertSame(['email', 'tel', 'lat', 'taille', 'code', 'texte', 'absent'], array_keys($erreurs));
    }

    public function testTableauRefuse(): void
    {
        self::assertArrayHasKey('email', Validator::verifier(['email' => ['x']], ['email' => 'requis']));
    }

    public function testRegleInconnue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Validator::verifier(['a' => 'b'], ['a' => 'inconnue']);
    }
}
