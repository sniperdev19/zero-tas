<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** Utilisateur authentifie, renseigne par les middlewares. */
    public ?array $utilisateur = null;

    /** Parametres de route, ex. {id}. */
    public array $params = [];

    public function __construct(
        public readonly string $methode,
        public readonly string $chemin,
        public readonly array $post = [],
        public readonly array $query = [],
        private readonly array $entetes = [],
        public readonly string $ip = '127.0.0.1',
        public readonly string $base = ''
    ) {
    }

    public static function capturer(): self
    {
        $chemin = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

        // Sous Apache (WAMP) l'application peut vivre dans un sous-dossier.
        $base = PHP_SAPI === 'cli-server'
            ? ''
            : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        if ($base !== '' && str_starts_with($chemin, $base)) {
            $chemin = substr($chemin, strlen($base));
        }
        $chemin = '/' . trim($chemin, '/');

        $entetes = [];
        foreach ($_SERVER as $cle => $valeur) {
            if (str_starts_with($cle, 'HTTP_')) {
                $entetes[strtolower(str_replace('_', '-', substr($cle, 5)))] = (string) $valeur;
            }
        }
        if (!isset($entetes['authorization']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $entetes['authorization'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        $post = $_POST;
        if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $json = json_decode((string) file_get_contents('php://input'), true);
            $post = is_array($json) ? $json : [];
        }

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $chemin,
            $post,
            $_GET,
            $entetes,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $base
        );
    }

    public function entete(string $nom): string
    {
        return $this->entetes[strtolower($nom)] ?? '';
    }

    /** Champ POST sous forme de texte ; un tableau envoye a la place est ignore. */
    public function champ(string $nom): string
    {
        $valeur = $this->post[$nom] ?? '';

        return is_scalar($valeur) ? (string) $valeur : '';
    }

    public function jetonBearer(): ?string
    {
        return preg_match('/^Bearer\s+([A-Za-z0-9\-_.~+\/=]+)$/i', $this->entete('authorization'), $m) ? $m[1] : null;
    }

    public function estApi(): bool
    {
        return $this->chemin === '/api' || str_starts_with($this->chemin, '/api/');
    }
}
