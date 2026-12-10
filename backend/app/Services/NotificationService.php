<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Notification;

/** Notifications visibles dans l'application ; l'envoi push arrive en phase 5. */
final class NotificationService
{
    public function notifier(array $destinataires, ?int $signalementId, string $titre, string $message): void
    {
        foreach ($destinataires as $id) {
            Notification::inserer((int) $id, $signalementId, mb_substr($titre, 0, 100), mb_substr($message, 0, 255));
        }
    }
}
