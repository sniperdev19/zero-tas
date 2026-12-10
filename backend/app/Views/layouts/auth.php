<?php use App\Core\View; ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($titre ?? 'Connexion') ?> · Zéro Tas</title>
    <link rel="stylesheet" href="<?= View::url('/assets/css/app.css') ?>">
    <script src="<?= View::url('/assets/js/app.js') ?>" defer></script>
</head>
<body>
<main class="auth">
    <section class="auth-visuel">
        <div class="marque">
            <img src="<?= View::url('/assets/img/logo.svg') ?>" alt="" width="48" height="48">
            <p><strong>Zéro Tas</strong><span>Ma ville propre</span></p>
        </div>
        <div class="accroche">
            <h2>Chaque tas signalé,<br>chaque quartier suivi.</h2>
            <p>Validez les signalements des habitants, planifiez les tournées et suivez la propreté de Yamoussoukro en temps réel.</p>
            <?php if (isset($resume)): ?>
            <dl class="chiffres">
                <div><dd><?= View::e($resume['signales']) ?></dd><dt>signalements ce mois</dt></div>
                <div><dd><?= View::e($resume['taux']) ?></dd><dt>ramassés</dt></div>
                <div><dd><?= View::e($resume['delai']) ?></dd><dt>délai moyen</dt></div>
            </dl>
            <?php endif ?>
        </div>
    </section>
    <section class="auth-panneau">
        <div class="auth-boite">
            <?= $contenu ?>
            <p class="mention">Zéro Tas · Service de propreté · Données protégées (loi n° 2013-450, ARTCI)</p>
        </div>
    </section>
</main>
</body>
</html>
