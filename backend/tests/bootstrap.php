<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

// PHPUnit installe ses propres gestionnaires d'erreurs.
restore_error_handler();
restore_exception_handler();
