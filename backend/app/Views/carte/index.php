<?php

use App\Controllers\Web\CarteController;
use App\Core\Format;
use App\Core\View;

?>
<div class="vue-carte">
    <form class="bloc panneau" id="filtres-carte">
        <h2>Filtres</h2>
        <fieldset><legend>Statut</legend>
            <?php foreach (CarteController::STATUTS as $statut): ?>
            <label><input type="checkbox" name="statut" value="<?= $statut ?>"<?= $statut === 'ramasse' ? '' : ' checked' ?>>
                <span class="badge s-<?= $statut ?>"><?= View::e(Format::STATUTS[$statut]) ?></span>
                <b><?= View::e($comptes[$statut] ?? 0) ?></b></label>
            <?php endforeach ?>
            <small class="discret">Ramassés : mois en cours.</small>
        </fieldset>
        <fieldset><legend>Type de déchets (couleur du repère)</legend>
            <?php foreach ($types as $t): ?><p><?= Format::pastille($t['couleur_hex']) ?> <?= View::e($t['libelle']) ?></p><?php endforeach ?>
            <small class="discret">Le contour du repère donne le statut.</small>
        </fieldset>
        <label>Quartier
            <select name="quartier"><option value="">Tous les quartiers</option>
                <?php foreach ($quartiers as $q): ?><option value="<?= View::e($q['id']) ?>"><?= View::e($q['nom']) ?></option><?php endforeach ?>
            </select></label>
        <button class="btn" type="reset">Réinitialiser</button>
    </form>
    <div class="bloc sans-marge">
        <div class="carte grande" data-carte="signalements" data-source="<?= View::url('/carte/donnees') ?>"></div>
    </div>
</div>
