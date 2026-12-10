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
        public readonly string $base = '',
        private readonly array $fichiers = []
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

        // Seuls les fichiers reellement recus par HTTP sont transmis a l'application.
        $fichiers = [];
        $tropGros = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > self::octets((string) ini_get('post_max_size'));
        foreach ($_FILES as $nom => $f) {
            if (!is_string($f['tmp_name'])) {
                continue;
            }
            if ($f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) {
                $fichiers[$nom] = $f['tmp_name'];
            } elseif (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                $tropGros = true;
            }
        }
        // Au-dela de post_max_size, PHP vide $_POST et $_FILES sans erreur.
        if ($tropGros) {
            $post['_envoi_trop_gros'] = '1';
        }

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $chemin,
            $post,
            $_GET,
            $entetes,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $base,
            $fichiers
        );
    }

    private static function octets(string $valeur): int
    {
        $n = (int) $valeur;

        return match (strtoupper(substr(trim($valeur), -1))) {
            'G' => $n << 30,
            'M' => $n << 20,
            'K' => $n << 10,
            default => $n ?: PHP_INT_MAX,
        };
    }

    /** Chemin temporaire d'un fichier envoye, ou null. */
    public function fichier(string $nom): ?string
    {
        return $this->fichiers[$nom] ?? null;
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
