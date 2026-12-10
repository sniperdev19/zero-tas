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

## Lancer

- WAMP : http://localhost/PROJETS/zero-tas/backend/public/
- ou `php -S 127.0.0.1:8000 -t public public/index.php`

En local, le code SMS de connexion est écrit dans `storage/logs/sms.log`.

## Tests

```
vendor\bin\phpunit
```

Les tests d'API utilisent la base `zero_tas` ; leurs écritures sont annulées après chaque test.
