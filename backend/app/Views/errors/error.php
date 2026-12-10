<?php use App\Core\View; ?>
<h1><?= View::e($titre) ?></h1>
<p class="sous-titre"><?= View::e($message) ?></p>
<p class="info"><a href="<?= View::url('/') ?>">Retour à l'accueil</a></p>
