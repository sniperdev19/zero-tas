<?php

use App\Core\Csrf;
use App\Core\View;

?>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>
<form class="bloc auth-boite" method="post" action="<?= View::url('/mot-de-passe') ?>">
    <?= Csrf::champ() ?>
    <?php if ($utilisateur['doit_changer_mot_de_passe']): ?>
    <p class="avertissement">Votre mot de passe est provisoire : choisissez le vôtre pour continuer.</p>
    <?php endif ?>
    <label for="actuel">Mot de passe actuel</label>
    <input type="password" id="actuel" name="actuel" required autocomplete="current-password">
    <label for="nouveau">Nouveau mot de passe (10 caractères minimum)</label>
    <input type="password" id="nouveau" name="nouveau" minlength="10" required autocomplete="new-password">
    <label for="confirmation">Confirmer le nouveau mot de passe</label>
    <input type="password" id="confirmation" name="confirmation" minlength="10" required autocomplete="new-password">
    <button type="submit" class="bouton">Enregistrer</button>
</form>
