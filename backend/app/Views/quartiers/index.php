<?php

use App\Core\Csrf;
use App\Core\View;
use App\Services\StatistiqueService;

$admin = $utilisateur['role'] === 'admin';
$sansContour = array_column(array_filter($quartiers, static fn ($q) => $q['contour_geojson'] === null), 'nom');
?>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>
<div class="fiche">
    <div class="bloc sans-marge">
        <div class="carte grande" data-carte="quartiers" data-source="<?= View::url('/quartiers/donnees') ?>"></div>
    </div>
    <div>
        <div class="tableau bloc sans-marge">
            <table>
                <thead><tr><th>Quartier</th><th>Équipe</th><th>Signalés</th><th>Ramassage</th><th>Contour</th><?php if ($admin): ?><th></th><?php endif ?></tr></thead>
                <tbody>
                <?php foreach ($quartiers as $q): $t = StatistiqueService::taux($q); ?>
                <tr>
                    <td><strong><?= View::e($q['nom']) ?></strong><?= $q['actif'] ? '' : ' <small class="discret">(inactif)</small>' ?></td>
                    <td><?= View::e($q['equipes'] === null ? '–' : str_replace('Équipe ', '', $q['equipes'])) ?></td>
                    <td><?= View::e($q['signales']) ?></td>
                    <td><?= $t === null ? '–' : $t . ' %' ?></td>
                    <td><?= $q['contour_geojson'] === null ? '<span class="manque" title="Pas de contour">⚠</span>' : '<span class="ok" title="Contour importé">✓</span>' ?></td>
                    <?php if ($admin): ?><td><a href="<?= View::url('/quartiers?modifier=' . $q['id']) ?>">Modifier</a></td><?php endif ?>
                </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <?php if ($admin): ?>
        <section class="bloc depot">
            <h2>Importer des contours GeoJSON</h2>
            <p class="discret">Chaque polygone doit avoir une propriété « nom » identique au nom du quartier.</p>
            <form method="post" action="<?= View::url('/quartiers/importer') ?>" enctype="multipart/form-data">
                <?= Csrf::champ() ?>
                <input type="file" name="contours" accept=".geojson,.json" required aria-label="Fichier GeoJSON">
                <button class="btn plein" type="submit">Importer</button>
            </form>
        </section>

        <section class="bloc">
            <h2><?= $edition === null ? 'Ajouter un quartier' : View::e('Modifier ' . $edition['nom']) ?></h2>
            <form class="saisie" method="post" action="<?= View::url($edition === null ? '/quartiers' : '/quartiers/' . $edition['id']) ?>">
                <?= Csrf::champ() ?>
                <label>Nom <input name="nom" maxlength="80" required value="<?= View::e($edition['nom'] ?? '') ?>"></label>
                <label>Latitude du centre <input name="centre_lat" inputmode="decimal" required value="<?= View::e($edition['centre_lat'] ?? '') ?>"></label>
                <label>Longitude du centre <input name="centre_lng" inputmode="decimal" required value="<?= View::e($edition['centre_lng'] ?? '') ?>"></label>
                <label class="case"><input type="checkbox" name="actif" value="1"<?= $edition === null || $edition['actif'] ? ' checked' : '' ?>> Actif</label>
                <button class="btn plein" type="submit">Enregistrer</button>
                <?php if ($edition !== null): ?><a class="btn" href="<?= View::url('/quartiers') ?>">Annuler</a><?php endif ?>
            </form>
        </section>
        <?php endif ?>

        <?php if ($sansContour !== []): ?>
        <p class="avertissement"><?= View::e(implode(', ', $sansContour)) ?> : pas de contour, rattachement au centre le plus proche (1,5 km au plus).</p>
        <?php endif ?>
    </div>
</div>
