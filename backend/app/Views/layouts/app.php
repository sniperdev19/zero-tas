<?php

use App\Core\Csrf;
use App\Core\View;

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($titre) ?> · Zéro Tas</title>
    <link rel="stylesheet" href="<?= View::url('/assets/css/app.css') ?>">
</head>
<body class="app">
<aside class="menu">
    <div class="marque">
        <img src="<?= View::url('/assets/img/logo.svg') ?>" alt="" width="38" height="38">
        <p><strong>Zéro Tas</strong><span>Ma ville propre</span></p>
    </div>
    <nav><a class="actif" href="<?= View::url('/') ?>">Tableau de bord</a></nav>
    <div class="compte">
        <p><strong><?= View::e($utilisateur['prenoms'] . ' ' . $utilisateur['nom']) ?></strong><span><?= View::e($utilisateur['role_libelle']) ?></span></p>
        <form method="post" action="<?= View::url('/deconnexion') ?>">
            <?= Csrf::champ() ?>
            <button type="submit">Se déconnecter</button>
        </form>
    </div>
</aside>
<main class="page">
    <h1><?= View::e($titre) ?></h1>
    <?= $contenu ?>
</main>
</body>
</html>
