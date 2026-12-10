<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Connexion</h1>
<p class="sous-titre">Espace superviseur et administrateur</p>

<?php if ($alerte !== null): ?>
    <p class="alerte" role="alert"><?= View::e($alerte) ?></p>
<?php endif ?>

<form method="post" action="<?= View::url('/connexion') ?>">
    <?= Csrf::champ() ?>

    <label for="email">Adresse email</label>
    <input type="email" id="email" name="email" value="<?= View::e($email) ?>" maxlength="150" autocomplete="username" required autofocus>
    <?php if (isset($erreurs['email'])): ?><p class="erreur"><?= View::e($erreurs['email']) ?></p><?php endif ?>

    <label for="mot_de_passe">Mot de passe</label>
    <div class="champ-secret">
        <input type="password" id="mot_de_passe" name="mot_de_passe" maxlength="200" autocomplete="current-password" required>
        <button type="button" data-voir="mot_de_passe" aria-pressed="false">Afficher</button>
    </div>
    <?php if (isset($erreurs['mot_de_passe'])): ?><p class="erreur"><?= View::e($erreurs['mot_de_passe']) ?></p><?php endif ?>

    <button type="submit" class="bouton">Continuer</button>
</form>

<p class="info">Un <strong>code de vérification</strong> sera envoyé par SMS au numéro enregistré sur votre compte.</p>
