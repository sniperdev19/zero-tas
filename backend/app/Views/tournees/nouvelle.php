<?php

use App\Core\Csrf;
use App\Core\Format;
use App\Core\View;

$km = static fn (float $v): string => number_format($v, 2, ',', ' ') . ' km';
?>
<p class="fil"><a href="<?= View::url('/tournees') ?>">Tournées</a> › <strong>Nouvelle tournée</strong></p>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>
<?php if ($equipe === null): ?>
<p class="bloc">Aucune équipe active. <a href="<?= View::url('/equipes') ?>">Créer une équipe</a></p>
<?php return; endif ?>

<div class="preparation">
    <div>
        <section class="bloc">
            <h2>1. Équipe</h2>
            <form class="filtres" action="<?= View::url('/tournees/nouvelle') ?>">
                <select name="equipe" aria-label="Équipe">
                    <?php foreach ($equipes as $e): ?>
                    <option value="<?= (int) $e['id'] ?>"<?= $e['id'] === $equipe['id'] ? ' selected' : '' ?>><?= View::e($e['nom']) ?></option>
                    <?php endforeach ?>
                </select>
                <input type="hidden" name="date" value="<?= View::e($date) ?>">
                <button class="btn" type="submit">Choisir</button>
            </form>
            <p class="discret">Départ et retour : <?= View::e($depot['libelle'] . ' · ' . number_format($depot['lat'], 4, '.', '') . ', ' . number_format($depot['lng'], 4, '.', '')) ?></p>
            <p class="discret">Quartiers couverts : <?= View::e(implode(', ', array_column($quartiers, 'nom')) ?: 'aucun') ?> · <?= View::e($equipe['capacite_signalements']) ?> étapes au maximum</p>
        </section>
    </div>

    <form class="preparation-formulaire" method="post" action="<?= View::url('/tournees/nouvelle') ?>">
        <?= Csrf::champ() ?>
        <input type="hidden" name="equipe" value="<?= (int) $equipe['id'] ?>">
        <section class="bloc">
            <h2>2. Signalements validés <span class="discret"><?= count($coches) ?> / <?= count($candidats) ?> cochés</span></h2>
            <?php foreach ($candidats as $s): ?>
            <label class="choix">
                <input type="checkbox" name="signalements[]" value="<?= (int) $s['id'] ?>"<?= in_array((int) $s['id'], $coches, true) ? ' checked' : '' ?>>
                <span><b><?= View::e($s['reference']) ?></b> <?= Format::pastille($s['couleur_hex']) ?> <?= View::e($s['type_libelle']) ?>
                    <small><?= View::e($s['quartier'] . ' · ' . Format::TAILLES[$s['taille']] . ' · ' . Format::ilYA($s['cree_le'])) ?></small></span>
                <strong class="score <?= Format::priorite((int) $s['score_priorite']) ?>"><?= View::e($s['score_priorite']) ?></strong>
            </label>
            <?php endforeach ?>
            <?php if ($candidats === []): ?><p class="discret">Aucun signalement validé dans les quartiers de cette équipe.</p><?php endif ?>
        </section>

        <section class="bloc">
            <h2>3. Itinéraire optimisé</h2>
            <label for="date">Jour de la tournée</label>
            <input type="date" id="date" name="date" value="<?= View::e($date) ?>" min="<?= gmdate('Y-m-d') ?>" required>
            <?php if ($apercu !== null): ?>
            <div class="carte apercu" data-carte="tournee" data-trajet="<?= View::e(json_encode($trajet)) ?>"></div>
            <p><strong><?= View::e($km($apercu['km'])) ?></strong> estimés
                <?php if ($apercu['km_voisin'] - $apercu['km'] >= 0.01): ?>
                <span class="discret">— <?= View::e($km($apercu['km_voisin'] - $apercu['km'])) ?> de moins que l'ordre « plus proche voisin » (<?= View::e($km($apercu['km_voisin'])) ?>)</span>
                <?php endif ?></p>
            <ol class="ordre">
                <?php foreach ($apercu['etapes'] as $s): ?><li><?= View::e($s['reference'] . ' · ' . $s['quartier']) ?></li><?php endforeach ?>
            </ol>
            <?php endif ?>
            <button class="btn large" type="submit" name="action" value="recalculer">Recalculer l'itinéraire</button>
            <button class="btn large" type="submit" name="action" value="brouillon">Enregistrer en brouillon</button>
            <button class="btn plein large" type="submit" name="action" value="planifier">Planifier la tournée</button>
            <p class="discret">Les signalements passent en « Assigné » à la planification.</p>
        </section>
    </form>
</div>
