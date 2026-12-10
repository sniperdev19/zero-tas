<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;
    /** @var list<callable> a executer une fois la transaction validee */
    private static array $suites = [];

    /** Differe un effet exterieur (push) : jamais avant la validation, jamais si elle echoue (cycle.md). */
    public static function apresValidation(callable $suite): void
    {
        if (self::pdo()->inTransaction()) {
            self::$suites[] = $suite;

            return;
        }
        self::executer($suite);
    }

    private static function executer(callable $suite): void
    {
        try {
            $suite();
        } catch (\Throwable $e) {
            // L'action est deja enregistree : un envoi rate ne doit pas la faire echouer.
            Logger::erreur($e);
        }
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $pdo = new PDO(
                sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    Env::get('DB_HOST', '127.0.0.1'),
                    Env::get('DB_PORT', '3306'),
                    Env::get('DB_NAME', 'zero_tas')
                ),
                Env::get('DB_USER'),
                Env::get('DB_PASS'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            // Les tables sont en utf8mb4_unicode_ci et les dates en UTC.
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'");
            self::$pdo = $pdo;
        }

        return self::$pdo;
    }

    /** Transaction ; imbriquee dans une autre, elle devient un point de reprise. */
    public static function transaction(callable $travail): mixed
    {
        static $niveau = 0;
        $pdo = self::pdo();
        $point = $pdo->inTransaction() ? 'sp_' . ++$niveau : null;
        $point === null ? $pdo->beginTransaction() : $pdo->exec("SAVEPOINT $point");
        if ($point === null) {
            self::$suites = [];
        }
        $avant = count(self::$suites);

        try {
            $resultat = $travail();
            if ($point === null) {
                $pdo->commit();
                [$suites, self::$suites] = [self::$suites, []];
                array_map(self::executer(...), $suites);
            } else {
                $pdo->exec("RELEASE SAVEPOINT $point");
            }

            return $resultat;
        } catch (\Throwable $e) {
            array_splice(self::$suites, $avant);
            // Apres un interblocage, MySQL a deja annule la transaction.
            try {
                $point === null ? $pdo->rollBack() : $pdo->exec("ROLLBACK TO SAVEPOINT $point");
            } catch (\PDOException) {
            }
            throw $e;
        }
    }

    public static function requete(string $sql, array $params = []): \PDOStatement
    {
        $statement = self::pdo()->prepare($sql);
        $statement->execute($params);

        return $statement;
    }
}
