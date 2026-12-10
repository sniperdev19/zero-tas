<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Appareil;
use App\Models\Notification;

/** Notifications visibles dans l'application, doublees d'un push si un appareil est inscrit. */
final class NotificationService
{
    public function notifier(array $destinataires, ?int $signalementId, string $titre, string $message): void
    {
        $aPousser = [];
        foreach ($destinataires as $id) {
            $push = Appareil::aUnAppareil((int) $id);
            $notification = Notification::inserer(
                (int) $id,
                $signalementId,
                mb_substr($titre, 0, 100),
                mb_substr($message, 0, 255),
                $push ? 'push' : 'interne'
            );
            if ($push) {
                $aPousser[] = $notification;
            }
        }
        if ($aPousser !== []) {
            Database::apresValidation(static fn () => (new PushService())->envoyer($aPousser));
        }
    }
}
