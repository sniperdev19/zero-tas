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
