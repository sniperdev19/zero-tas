<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use App\Core\Logger;

/** Fournisseur SMS a choisir (memoire.md, point ouvert n°4). Hors production, le SMS est simule. */
final class SmsService
{
    public function envoyer(string $telephone, string $message): void
    {
        if (Env::production() || Env::get('SMS_DRIVER') !== 'log') {
            throw new \RuntimeException('Aucun fournisseur SMS configuré.');
        }
        Logger::ecrire('sms.log', $telephone . ' : ' . $message);
    }
}
