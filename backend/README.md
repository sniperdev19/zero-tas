# Zéro Tas — backend

PHP 8.2, MySQL 8. Les commandes se lancent depuis ce dossier (WAMP : `D:\wamp64\bin\php\php8.2.0\php.exe`).

## Installation

```
composer install
copy .env.example .env        (en local : APP_ENV=local, SMS_DRIVER=log)
mysql -uroot --default-character-set=utf8mb4 < database/zero_tas.sql
php bin/cron.php init-admin admin@zerotas.ci
php bin/cron.php init-admin superviseur@zerotas.ci
```

Base déjà installée : appliquer les nouveaux fichiers de `database/migrations/`, dans l'ordre des noms.

```
mysql -uroot --default-character-set=utf8mb4 zero_tas < database/migrations/20261210_1200_tournees_et_agents.sql
```

Un agent n'a pas de mot de passe au départ : le superviseur en définit un provisoire dans l'écran « Équipes ».

## Tâches planifiées

```
php bin/cron.php priorites   recalcule les scores des tas validés ou assignés
php bin/cron.php rappels     prévient les superviseurs des signalements en attente depuis plus de 48 h
php bin/cron.php purge       codes SMS et jetons expirés, photos au-delà de la durée de conservation
php bin/cron.php push        renvoie les notifications push restées en attente (moins de 24 h)
```

Chaque passage écrit une ligne dans `storage/logs/cron-AAAA-MM-JJ.log` et au journal d'audit (pour `push`,
au journal seulement quand quelque chose est parti).

Linux (crontab, heure du serveur en UTC) :

```
0 2 * * *    php /chemin/backend/bin/cron.php priorites
10 2 * * *   php /chemin/backend/bin/cron.php purge
0 7 * * *    php /chemin/backend/bin/cron.php rappels
*/5 * * * *  php /chemin/backend/bin/cron.php push
```

Windows : créer les mêmes tâches dans le Planificateur de tâches, par exemple
`schtasks /create /tn "ZeroTas priorites" /sc daily /st 02:00 /tr "D:\wamp64\bin\php\php8.2.0\php.exe D:\wamp64\www\PROJETS\zero-tas\backend\bin\cron.php priorites"`.

## Notifications push

`PUSH_DRIVER=log` (défaut) écrit les messages dans `storage/logs/push.log` ; `PUSH_DRIVER=expo` les envoie au
service Expo. Seul le titre et le texte partent, jamais de nom ni de photo.

## Lancer

- WAMP : http://localhost/PROJETS/zero-tas/backend/public/
- ou `php -d upload_max_filesize=6M -d post_max_size=8M -S 127.0.0.1:8000 -t public public/index.php`

Les photos peuvent peser 5 Mo : les limites PHP sont relevées pour ce projet seul dans `public/.htaccess`
(module Apache) et `public/.user.ini` (PHP-FPM).

En local, le code SMS de connexion est écrit dans `storage/logs/sms.log`.

## Tests

```
vendor\bin\phpunit
```

Les tests d'API utilisent la base `zero_tas` ; leurs écritures sont annulées après chaque test.
