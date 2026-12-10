<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $motif, array $action, array $filtres = []): void
    {
        $this->ajouter('GET', $motif, $action, $filtres);
    }

    public function post(string $motif, array $action, array $filtres = []): void
    {
        $this->ajouter('POST', $motif, $action, $filtres);
    }

    public function patch(string $motif, array $action, array $filtres = []): void
    {
        $this->ajouter('PATCH', $motif, $action, $filtres);
    }

    public function ajouter(string $methode, string $motif, array $action, array $filtres = []): void
    {
        // {id} n'accepte que des chiffres, les autres parametres un segment simple.
        $regex = preg_replace_callback(
            '/\{(\w+)\}|[^{]+/',
            static fn (array $m): string => isset($m[1])
                ? '(?<' . $m[1] . '>' . ($m[1] === 'id' ? '\d+' : '[^/]+') . ')'
                : preg_quote($m[0], '#'),
            $motif
        );

        $this->routes[] = [
            'methode' => $methode,
            'regex' => '#^' . $regex . '$#D',
            'action' => $action,
            'filtres' => $filtres,
        ];
    }

    /** @return array{action: array, filtres: array, params: array}|null */
    public function trouver(string $methode, string $chemin): ?array
    {
        $methode = $methode === 'HEAD' ? 'GET' : $methode;

        foreach ($this->routes as $route) {
            if ($route['methode'] === $methode && preg_match($route['regex'], $chemin, $m)) {
                return [
                    'action' => $route['action'],
                    'filtres' => $route['filtres'],
                    'params' => array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY),
                ];
            }
        }

        return null;
    }
}
