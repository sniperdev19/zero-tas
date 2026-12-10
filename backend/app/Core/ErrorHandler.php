<?php

declare(strict_types=1);

namespace App\Core;

final class ErrorHandler
{
    public static function enregistrer(): void
    {
        set_error_handler(static function (int $niveau, string $message, string $fichier, int $ligne): bool {
            if (!(error_reporting() & $niveau)) {
                return false;
            }
            throw new \ErrorException($message, 0, $niveau, $fichier, $ligne);
        });

        // Erreurs hors du Kernel (demarrage, configuration).
        set_exception_handler(static function (\Throwable $e): void {
            Logger::erreur($e);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo 'Erreur serveur.';
        });
    }

    /** Transforme une exception en reponse, sans jamais divulguer de detail technique. */
    public static function reponse(\Throwable $e, bool $api): Response
    {
        if ($e instanceof HttpException) {
            $statut = $e->statut;
            $code = $e->codeErreur;
            $message = $e->getMessage();
        } else {
            Logger::erreur($e);
            $statut = 500;
            $code = 'erreur_serveur';
            $message = Env::debug() ? $e->getMessage() : 'Une erreur est survenue.';
        }

        if ($api) {
            return Response::erreur($statut, $code, $message, $e instanceof HttpException ? $e->champs : []);
        }

        return Response::html(View::rendre('errors/error', [
            'titre' => 'Erreur ' . $statut,
            'message' => $message,
        ], 'layouts/auth'), $statut);
    }
}
