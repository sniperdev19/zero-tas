<?php

declare(strict_types=1);

namespace App\Core;

final class HttpException extends \RuntimeException
{
    public function __construct(
        public readonly int $statut,
        public readonly string $codeErreur,
        string $message,
        public readonly array $champs = []
    ) {
        parent::__construct($message);
    }

    public static function nonAuthentifie(): self
    {
        return new self(401, 'non_authentifie', 'Authentification requise.');
    }

    public static function accesRefuse(string $message = 'Accès refusé.'): self
    {
        return new self(403, 'acces_refuse', $message);
    }

    public static function introuvable(): self
    {
        return new self(404, 'introuvable', 'Ressource introuvable.');
    }

    /** @param array<string, string> $champs */
    public static function validation(array $champs): self
    {
        return new self(422, 'validation', 'Certains champs sont invalides.', $champs);
    }

    public static function regleMetier(string $message): self
    {
        return new self(409, 'regle_metier', $message);
    }

    public static function tropDeRequetes(): self
    {
        return new self(429, 'trop_de_requetes', 'Trop de requêtes. Réessayez plus tard.');
    }
}
