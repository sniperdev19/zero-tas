<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use App\Core\Logger;
use App\Models\Appareil;
use App\Models\Notification;

/** Envoi au service Expo Push. PUSH_DRIVER=log (defaut) ecrit dans storage/logs/push.log. */
final class PushService
{
    private const URL = 'https://exp.host/--/api/v2/push/send';
    private const DELAI_SECONDES = 5;
    private const PAR_LOT = 100;

    private ?\Closure $transport;

    /** @param ?\Closure $transport fn(array $messages): ?array — la liste « data » d'Expo, null si echec */
    public function __construct(?\Closure $transport = null)
    {
        $this->transport = $transport;
    }

    /** Envoie ces notifications ; retourne le nombre parti. */
    public function envoyer(array $ids): int
    {
        return $ids === [] ? 0 : $this->partir(Notification::aEnvoyer($ids, '1970-01-01', '9999-12-31'));
    }

    /** Reprise par le cron : les push de moins de 24 h restes en attente depuis plus de 2 minutes. */
    public function renvoyer(): int
    {
        return $this->partir(Notification::aEnvoyer(
            null,
            gmdate('Y-m-d H:i:s', time() - 86400),
            gmdate('Y-m-d H:i:s', time() - 120)
        ));
    }

    private function partir(array $lignes): int
    {
        $envoyees = [];
        foreach (array_chunk($lignes, self::PAR_LOT) as $lot) {
            // Titre et texte seulement : ces messages passent par les serveurs d'Expo et de Google.
            $messages = array_map(static fn (array $n): array => [
                'to' => $n['jeton_push'],
                'title' => $n['titre'],
                'body' => $n['message'],
                'data' => ['signalement_id' => $n['signalement_id'] === null ? null : (int) $n['signalement_id']],
                'sound' => 'default',
                'channelId' => 'default',
            ], $lot);
            $reponses = ($this->transport ?? $this->defaut())($messages);
            if ($reponses === null) {
                continue;
            }
            foreach ($lot as $i => $n) {
                $reponse = $reponses[$i] ?? [];
                if (($reponse['status'] ?? '') === 'ok') {
                    $envoyees[(int) $n['id']] = true;
                } elseif (($reponse['details']['error'] ?? '') === 'DeviceNotRegistered') {
                    Appareil::desactiver($n['jeton_push']);
                }
            }
        }
        array_map(Notification::marquerEnvoyee(...), array_keys($envoyees));

        return count($envoyees);
    }

    private function defaut(): \Closure
    {
        if (Env::get('PUSH_DRIVER', 'log') !== 'expo') {
            return static function (array $messages): array {
                foreach ($messages as $m) {
                    Logger::ecrire('push.log', "{$m['title']} — {$m['body']}");
                }

                return array_fill(0, count($messages), ['status' => 'ok']);
            };
        }

        return static function (array $messages): ?array {
            $appel = curl_init(self::URL);
            curl_setopt_array($appel, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($messages, JSON_THROW_ON_ERROR),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => self::DELAI_SECONDES,
                CURLOPT_TIMEOUT => self::DELAI_SECONDES,
            ]);
            $corps = curl_exec($appel);
            $statut = curl_getinfo($appel, CURLINFO_RESPONSE_CODE);
            curl_close($appel);
            $data = is_string($corps) && $statut === 200 ? (json_decode($corps, true)['data'] ?? null) : null;
            if (!is_array($data)) {
                Logger::ecrire('push.log', "Envoi refuse par le service push (HTTP $statut).");

                return null;
            }

            return $data;
        };
    }
}
