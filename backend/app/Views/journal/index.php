<?php

use App\Core\Format;
use App\Core\View;

$lien = static fn (string $chemin, array $change = []): string => View::url($chemin . '?' . http_build_query(
    array_filter($change + $filtres, static fn ($v) => $v !== '')
));
$choisi = static fn (bool $oui): string => $oui ? ' selected' : '';
?>
<form class="filtres" action="<?= View::url('/journal') ?>">
    <select name="auteur" aria-label="Auteur"><option value="">Tous les utilisateurs</option>
        <option value="systeme"<?= $choisi($filtres['auteur'] === 'systeme') ?>>Système / anonyme</option>
        <?php foreach ($auteurs as $a): ?><option value="<?= (int) $a['id'] ?>"<?= $choisi($filtres['auteur'] === (string) $a['id']) ?>><?= View::e(trim($a['nom'] . ' ' . $a['prenoms']) ?: $a['telephone']) ?></option><?php endforeach ?></select>
    <select name="action" aria-label="Action"><option value="">Toutes les actions</option>
        <?php foreach ($actions as $a): ?><option<?= $choisi($filtres['action'] === $a) ?>><?= View::e($a) ?></option><?php endforeach ?></select>
    <select name="entite" aria-label="Table"><option value="">Toutes les tables</option>
        <?php foreach ($entites as $t): ?><option<?= $choisi($filtres['entite'] === $t) ?>><?= View::e($t) ?></option><?php endforeach ?></select>
    <label>Du <input type="date" name="du" value="<?= View::e($filtres['du']) ?>"></label>
    <label>Au <input type="date" name="au" value="<?= View::e($filtres['au']) ?>"></label>
    <button class="btn plein" type="submit">Filtrer</button>
    <a class="btn" href="<?= View::url('/journal') ?>">Effacer</a>
    <span class="badge s-ramasse">Journal en insertion seule, non modifiable</span>
</form>

<div class="tableau bloc sans-marge">
    <table>
        <thead><tr><th>Date (UTC)</th><th>Auteur</th><th>Action</th><th>Élément</th><th>Avant</th><th>Après</th><th>IP</th></tr></thead>
        <tbody>
        <?php if ($lignes === []): ?><tr><td colspan="7" class="discret">Aucune entrée ne correspond.</td></tr><?php endif ?>
        <?php foreach ($lignes as $l): ?>
        <tr>
            <td class="discret"><?= View::e(Format::dateHeure($l['cree_le'])) ?></td>
            <td><strong><?= View::e(match (true) {
                $l['utilisateur_id'] !== null => Format::nom($l['nom'], $l['prenoms']),
                str_starts_with($l['action'], 'cron.') => 'Système (cron)',
                default => '–',
            }) ?></strong></td>
            <td><code<?= preg_match('/echec|rejeter|supprimer/', $l['action']) ? ' class="alerte-code"' : '' ?>><?= View::e($l['action']) ?></code></td>
            <td><?= View::e($l['entite']) ?><?= $l['entite_id'] === null ? '' : ' #' . View::e($l['entite_id']) ?></td>
            <td class="json discret"><?= View::e($l['ancienne_valeur'] ?? '–') ?></td>
            <td class="json"><?= View::e($l['nouvelle_valeur'] ?? '–') ?></td>
            <td class="discret"><?= View::e($l['ip'] ?? '–') ?></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <p class="pied"><span class="discret"><?= count($lignes) ?> sur <?= (int) $total ?> entrée(s)<?= $total > $maxExport ? " · export limité aux $maxExport plus récentes" : '' ?></span>
        <a class="btn" href="<?= $lien('/journal/export.csv') ?>" download>Exporter</a></p>
</div>

<?php if ($pages > 1): ?>
<nav class="pagination" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn" href="<?= $lien('/journal', ['page' => $page - 1]) ?>">‹ Plus récentes</a><?php endif ?>
    <span>Page <?= $page ?> sur <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn" href="<?= $lien('/journal', ['page' => $page + 1]) ?>">Plus anciennes ›</a><?php endif ?>
</nav>
<?php endif ?>
