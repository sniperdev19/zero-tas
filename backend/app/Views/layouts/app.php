<?php

use App\Core\Csrf;
use App\Core\View;

$icones = [
    'accueil' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
    'signalements' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
    'tournees' => '<path d="M1 3h15v13H1zM16 8h4l3 3v5h-7z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
    'equipes' => '<circle cx="9" cy="7" r="4"/><path d="M1 21v-2a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4v2M16 3.1a4 4 0 0 1 0 7.8M23 21v-2a4 4 0 0 0-3-3.9"/>',
    'carte' => '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15M15 6v15"/>',
    'quartiers' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
    'utilisateurs' => '<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4v2"/>',
    'statistiques' => '<path d="M3 3v18h18M8 17v-5M13 17V8M18 17v-3"/>',
    'parametres' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.100 2.100M4.9 19.100 7 17M17 7l2.100-2.100"/>',
    'journal' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
];
$liens = [
    'accueil' => ['/', 'Tableau de bord'],
    'signalements' => ['/signalements', 'Signalements'],
    'carte' => ['/carte', 'Carte'],
    'tournees' => ['/tournees', 'Tournées'],
    'equipes' => ['/equipes', 'Équipes'],
    'quartiers' => ['/quartiers', 'Quartiers'],
    'utilisateurs' => ['/utilisateurs', 'Utilisateurs'],
    'statistiques' => ['/statistiques', 'Statistiques'],
    'parametres' => ['/parametres', 'Paramètres'],
    'journal' => ['/journal', "Journal d'audit"],
];
if ($utilisateur['role'] !== 'admin') {
    unset($liens['utilisateurs'], $liens['parametres'], $liens['journal']);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($titre) ?> · Zéro Tas</title>
    <link rel="stylesheet" href="<?= View::url('/assets/css/app.css') ?>">
    <?php if ($carte): ?>
    <link rel="stylesheet" href="<?= View::url('/assets/vendor/leaflet/leaflet.css') ?>">
    <script src="<?= View::url('/assets/vendor/leaflet/leaflet.js') ?>" defer></script>
    <script src="<?= View::url('/assets/js/carte.js') ?>" defer></script>
    <?php endif ?>
</head>
<body class="app">
<aside class="menu">
    <div class="marque">
        <img src="<?= View::url('/assets/img/logo.svg') ?>" alt="" width="38" height="38">
        <p><strong>Zéro Tas</strong><span>Ma ville propre</span></p>
    </div>
    <nav>
        <?php foreach ($liens as $cle => [$chemin, $libelle]): ?>
        <?php if ($cle === 'quartiers'): ?><p>Administration</p><?php endif ?>
        <a href="<?= View::url($chemin) ?>"<?= $menu === $cle ? ' class="actif" aria-current="page"' : '' ?>>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icones[$cle] ?></svg>
            <span><?= View::e($libelle) ?></span>
            <?php if ($cle === 'signalements' && $enAttente > 0): ?><b title="En attente de validation"><?= View::e($enAttente) ?></b><?php endif ?>
        </a>
        <?php endforeach ?>
    </nav>
    <div class="compte">
        <p><strong><?= View::e($utilisateur['prenoms'] . ' ' . $utilisateur['nom']) ?></strong><span><?= View::e($utilisateur['role_libelle']) ?></span></p>
        <p><a href="<?= View::url('/mot-de-passe') ?>">Mot de passe</a></p>
        <form method="post" action="<?= View::url('/deconnexion') ?>">
            <?= Csrf::champ() ?>
            <button type="submit">Se déconnecter</button>
        </form>
    </div>
</aside>
<main class="page">
    <header class="entete">
        <div>
            <h1><?= View::e($titre) ?></h1>
            <?php if ($sousTitre !== null): ?><p><?= View::e($sousTitre) ?></p><?php endif ?>
        </div>
        <form action="<?= View::url('/signalements') ?>" role="search">
            <input type="search" name="q" maxlength="80" placeholder="Rechercher (réf., quartier…)" aria-label="Rechercher un signalement">
        </form>
    </header>
    <div class="contenu">
        <?php if ($flash !== null): ?><p class="info" role="status"><?= View::e($flash) ?></p><?php endif ?>
        <?= $contenu ?>
    </div>
</main>
</body>
</html>
