<?php

use App\Core\Csrf;
use App\Core\Format;
use App\Core\View;
use App\Services\ReglageService;

?>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>
<?php foreach ($types as $t): ?>
<form id="type-<?= (int) $t['id'] ?>" method="post" action="<?= View::url('/parametres/types/' . $t['id']) ?>"><?= Csrf::champ() ?></form>
<?php endforeach ?>

<div class="colonnes egales">
    <div>
        <section class="bloc sans-marge">
            <h2>Types de déchets</h2>
            <div class="tableau">
                <table class="types">
                    <thead><tr><th>Couleur</th><th>Libellé et code</th><th>Poids priorité</th><th>Actif</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($types as $t): $f = 'type-' . (int) $t['id']; $nom = View::e($t['libelle']); ?>
                    <tr>
                        <td><input type="color" name="couleur_hex" form="<?= $f ?>" value="<?= View::e(strtolower($t['couleur_hex'])) ?>" aria-label="Couleur de <?= $nom ?>"></td>
                        <td><input type="text" name="libelle" form="<?= $f ?>" maxlength="60" required value="<?= $nom ?>" aria-label="Libellé"><small class="discret"><?= View::e($t['code']) ?></small></td>
                        <td><input type="number" name="poids_priorite" form="<?= $f ?>" min="0" max="100" required value="<?= (int) $t['poids_priorite'] ?>" aria-label="Poids de <?= $nom ?>"></td>
                        <td><input type="checkbox" name="actif" form="<?= $f ?>" value="1"<?= $t['actif'] ? ' checked' : '' ?> aria-label="<?= $nom ?> actif"></td>
                        <td><button class="btn" type="submit" form="<?= $f ?>">Enregistrer</button></td>
                    </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        </section>
        <details class="bloc">
            <summary>+ Ajouter un type de déchets</summary>
            <form class="grille" method="post" action="<?= View::url('/parametres/types') ?>">
                <?= Csrf::champ() ?>
                <label>Libellé<input name="libelle" maxlength="60" required></label>
                <label>Code (non modifiable ensuite)<input name="code" maxlength="30" pattern="[a-z0-9_]{2,30}" required></label>
                <label>Poids priorité<input type="number" name="poids_priorite" min="0" max="100" required value="10"></label>
                <label>Couleur<input type="color" name="couleur_hex" value="#00965a"></label>
                <label class="case"><input type="checkbox" name="actif" value="1" checked> Actif</label>
                <button class="btn plein" type="submit">Ajouter</button>
            </form>
        </details>
    </div>

    <form class="bloc" method="post" action="<?= View::url('/parametres') ?>">
        <?= Csrf::champ() ?>
        <h2>Paramètres de l'application</h2>
        <?php foreach (ReglageService::NOMBRES as $cle => [$libelle, $unite, $min, $max]): ?>
        <label class="reglage"><span><?= View::e($libelle) ?></span>
            <input type="number" name="<?= $cle ?>" min="<?= $min ?>" max="<?= $max ?>" required value="<?= View::e($valeurs[$cle] ?? '') ?>"><small><?= View::e($unite) ?></small></label>
        <?php endforeach ?>

        <h2>Bonus de priorité selon la taille</h2>
        <?php foreach (ReglageService::TAILLES as $taille): ?>
        <label class="reglage"><span><?= View::e(Format::TAILLES[$taille]) ?></span>
            <input type="number" name="bonus_<?= $taille ?>" min="0" max="100" required value="<?= (int) ($bonus[$taille] ?? 0) ?>"><small>points</small></label>
        <?php endforeach ?>

        <h2>Dépôt des véhicules</h2>
        <label class="reglage"><span>Nom</span><input type="text" name="depot_libelle" maxlength="120" required value="<?= View::e($valeurs['depot_libelle'] ?? '') ?>"></label>
        <?php foreach (ReglageService::COORDONNEES as $cle => [$libelle]): ?>
        <label class="reglage"><span><?= View::e($libelle) ?></span><input type="text" name="<?= $cle ?>" inputmode="decimal" required value="<?= View::e($valeurs[$cle] ?? '') ?>"></label>
        <?php endforeach ?>

        <p class="avertissement">Chaque modification est enregistrée dans le journal d'audit (ancienne et nouvelle valeur). Les scores de priorité sont recalculés au prochain passage de la tâche de nuit.</p>
        <p class="droite"><a class="btn" href="<?= View::url('/parametres') ?>">Annuler</a><button class="btn plein" type="submit">Enregistrer</button></p>
    </form>
</div>
