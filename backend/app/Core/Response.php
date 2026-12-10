<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    public function __construct(
        public readonly string $corps = '',
        public readonly int $statut = 200,
        public array $entetes = []
    ) {
    }

    public static function html(string $corps, int $statut = 200): self
    {
        return new self($corps, $statut, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function json(array $contenu, int $statut = 200): self
    {
        return new self(
            json_encode($contenu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $statut,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }

    public static function image(string $contenu): self
    {
        return new self($contenu, 200, ['Content-Type' => 'image/jpeg']);
    }

    /** Fichier a telecharger. Le nom est fabrique par le serveur, jamais par le visiteur. */
    public static function csv(string $contenu, string $nom): self
    {
        return new self($contenu, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $nom . '"',
        ]);
    }

    public static function succes(mixed $donnees, int $statut = 200): self
    {
        return self::json(['ok' => true, 'data' => $donnees], $statut);
    }

    public static function erreur(int $statut, string $code, string $message, array $champs = []): self
    {
        $erreur = ['code' => $code, 'message' => $message];
        if ($champs !== []) {
            $erreur['champs'] = $champs;
        }

        return self::json(['ok' => false, 'erreur' => $erreur], $statut);
    }

    /** Chemin interne a l'application ; le Kernel ajoute le sous-dossier eventuel. */
    public static function redirection(string $chemin): self
    {
        return new self('', 302, ['Location' => $chemin]);
    }

    public function envoyer(): void
    {
        http_response_code($this->statut);
        foreach ($this->entetes as $nom => $valeur) {
            header($nom . ': ' . $valeur);
        }
        echo $this->corps;
    }
}
