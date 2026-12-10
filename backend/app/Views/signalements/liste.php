<?php

use App\Controllers\Web\SignalementController;
use App\Core\Format;
use App\Core\View;

// Lien vers la meme liste en changeant certains parametres.
$lien = static fn (array $change): string => View::url('/signalements?' . http_build_query(
    array_filter($change + array_diff_key($filtres, ['page' => 1]))
));
$choisi = static fn (bool $oui): string => $oui ? ' selected' : '';
?>
<nav class="onglets" aria-label="Statuts">
    <?php foreach (SignalementController::ONGLETS as $cle => [$libelle]): ?>
    <a href="<?= $lien(['onglet' => $cle]) ?>"<?= $filtres['onglet'] === $cle ? ' class="actif" aria-current="page"' : '' ?>><?= View::e($libelle) ?> <b><?= View::e($nombres[$cle]) ?></b></a>
    <?php endforeach ?>
</nav>

<form class="filtres" action="<?= View::url('/signalements') ?>">
    <input type="hidden" name="onglet" value="<?= View::e($filtres['onglet']) ?>">
    <input type="hidden" name="q" value="<?= View::e($filtres['q']) ?>">
    <select name="quartier_id" aria-label="Quartier"><option value="">Tous les quartiers</option>
        <?php foreach ($quartiers as $q): ?><option value="<?= View::e($q['id']) ?>"<?= $choisi($filtres['quartier_id'] === (int) $q['id']) ?>><?= View::e($q['nom']) ?></option><?php endforeach ?></select>
    <select name="type_dechet_id" aria-label="Type de déchets"><option value="">Tous les types</option>
        <?php foreach ($types as $t): ?><option value="<?= View::e($t['id']) ?>"<?= $choisi($filtres['type_dechet_id'] === (int) $t['id']) ?>><?= View::e($t['libelle']) ?></option><?php endforeach ?></select>
    <select name="taille" aria-label="Taille"><option value="">Toutes les tailles</option>
        <?php foreach (Format::TAILLES as $cle => $libelle): ?><option value="<?= $cle ?>"<?= $choisi($filtres['taille'] === $cle) ?>><?= View::e($libelle) ?></option><?php endforeach ?></select>
    <label>Du <input type="date" name="du" value="<?= View::e($filtres['du']) ?>"></label>
    <label>Au <input type="date" name="au" value="<?= View::e($filtres['au']) ?>"></label>
    <select name="tri" aria-label="Tri"><option value="priorite">Tri : priorité</option><option value="date"<?= $choisi($filtres['tri'] === 'date') ?>>Tri : date</option></select>
    <button class="btn plein" type="submit">Filtrer</button>
    <a class="btn" href="<?= View::url('/signalements') ?>">Effacer</a>
</form>
<?php if ($filtres['q'] !== ''): ?><p class="discret">Recherche : « <?= View::e($filtres['q']) ?> »</p><?php endif ?>

<div class="tableau bloc sans-marge">
    <table>
        <thead><tr><th>Signalement</th><th>Quartier</th><th>Type</th><th>Taille</th><th>Priorité</th><th>Confirm.</th><th>Statut</th><th>Date</th></tr></thead>
        <tbody>
        <?php if ($signalements === []): ?><tr><td colspan="8" class="discret">Aucun signalement ne correspond.</td></tr><?php endif ?>
        <?php foreach ($signalements as $s): ?>
        <tr>
            <td><a class="ref" href="<?= View::url('/signalements/' . $s['id']) ?>">
                <img src="<?= View::url('/signalements/' . $s['id'] . '/photo') ?>" alt="" width="40" height="40" loading="lazy">
                <span><strong><?= View::e($s['reference']) ?></strong><small>par <?= View::e(Format::nom($s['auteur_nom'], $s['auteur_prenoms'])) ?></small></span>
            </a></td>
            <td><?= View::e($s['quartier'] ?? 'Hors zone') ?></td>
            <td><span class="puce"><?= Format::pastille($s['couleur_hex']) ?> <?= View::e($s['type_libelle']) ?></span></td>
            <td><?= View::e(Format::TAILLES[$s['taille']]) ?></td>
            <td class="priorite"><progress class="<?= Format::priorite((int) $s['score_priorite']) ?>" max="100" value="<?= View::e($s['score_priorite']) ?>"></progress> <span class="score <?= Format::priorite((int) $s['score_priorite']) ?>"><?= View::e($s['score_priorite']) ?></span></td>
            <td><?= (int) $s['nb_confirmations'] ?: '–' ?></td>
            <td><span class="badge s-<?= View::e($s['statut']) ?>"><?= View::e(Format::STATUTS[$s['statut']]) ?></span></td>
            <td class="discret"><?= View::e(Format::ilYA($s['cree_le'])) ?></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>

<?php if ($pages > 1): ?>
<nav class="pagination" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn" href="<?= $lien(['page' => $page - 1]) ?>">‹ Précédent</a><?php endif ?>
    <span>Page <?= $page ?> sur <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn" href="<?= $lien(['page' => $page + 1]) ?>">Suivant ›</a><?php endif ?>
</nav>
<?php endif ?>
