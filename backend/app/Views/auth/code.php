<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Code de vérification</h1>
<p class="sous-titre">Saisissez le code à 6 chiffres envoyé par SMS.</p>

<?php if ($erreur !== null): ?>
    <p class="alerte" role="alert"><?= View::e($erreur) ?></p>
<?php endif ?>

<form method="post" action="<?= View::url('/connexion/code') ?>">
    <?= Csrf::champ() ?>

    <label for="code">Code SMS</label>
    <input type="text" id="code" name="code" class="code" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus>

    <button type="submit" class="bouton">Se connecter</button>
</form>

<p class="info"><a href="<?= View::url('/connexion') ?>">Recommencer la connexion</a> pour recevoir un nouveau code.</p>
