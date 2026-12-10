<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
ini_set('display_errors', '0');
// Les traces d'erreur ne doivent jamais contenir les arguments (mots de passe, codes).
ini_set('zend.exception_ignore_args', '1');

Dotenv\Dotenv::createImmutable(BASE_PATH)->safeLoad();

App\Core\ErrorHandler::enregistrer();

$router = new App\Core\Router();
(require BASE_PATH . '/config/routes.php')($router);

return new App\Core\Kernel($router);
