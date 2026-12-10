<?php

use App\Controllers\Web\TourneeController;
use App\Core\Format;
use App\Core\View;

$statuts = [
    'brouillon' => 'Brouillon', 'planifiee' => 'Planifiée', 'en_cours' => 'En cours',
    'terminee' => 'Terminée', 'annulee' => 'Annulée',
];
$superviseur = $utilisateur['role'] === 'superviseur';
?>
<div class="indicateurs">
    <article><h2>Tournées aujourd'hui</h2><strong><?= View::e($chiffres['tournees']) ?></strong></article>
    <article><h2>Étapes traitées aujourd'hui</h2><strong><?= View::e($chiffres['traitees'] . ' / ' . $chiffres['etapes']) ?></strong></article>
    <article><h2>Distance prévue</h2><strong><?= View::e(number_format((float) $chiffres['distance_km'], 2, ',', ' ')) ?> km</strong></article>
    <article><h2>Validés à planifier</h2><strong><?= View::e($aPlanifier) ?></strong></article>
</div>

<div class="barre">
    <nav class="onglets" aria-label="Filtrer les tournées">
        <?php foreach (TourneeController::ONGLETS as $cle => [$libelle]): ?>
        <a href="<?= View::url('/tournees?onglet=' . $cle . ($equipe ? '&equipe=' . $equipe : '')) ?>"<?= $cle === $onglet ? ' class="actif" aria-current="true"' : '' ?>><?= View::e($libelle) ?></a>
        <?php endforeach ?>
    </nav>
    <form class="filtres" action="<?= View::url('/tournees') ?>">
        <input type="hidden" name="onglet" value="<?= View::e($onglet) ?>">
        <select name="equipe" aria-label="Équipe">
            <option value="">Toutes les équipes</option>
            <?php foreach ($equipes as $e): ?>
            <option value="<?= (int) $e['id'] ?>"<?= (int) $e['id'] === $equipe ? ' selected' : '' ?>><?= View::e($e['nom']) ?></option>
            <?php endforeach ?>
        </select>
        <button class="btn" type="submit">Filtrer</button>
        <?php if ($superviseur): ?><a class="btn plein" href="<?= View::url('/tournees/nouvelle') ?>">+ Nouvelle tournée</a><?php endif ?>
    </form>
</div>

<section class="bloc sans-marge tableau">
    <table>
        <thead><tr><th>Référence</th><th>Équipe</th><th>Date</th><th>Étapes</th><th>Distance estimée</th><th>Avancement</th><th>Statut</th></tr></thead>
        <tbody>
        <?php foreach ($tournees as $t): ?>
            <tr>
                <td><a href="<?= View::url('/tournees/' . $t['id']) ?>"><?= View::e($t['reference']) ?></a></td>
                <td><?= View::e($t['equipe']) ?></td>
                <td><?= View::e(gmdate('d/m/Y', strtotime($t['date_prevue']))) ?></td>
                <td><?= View::e($t['nb_etapes']) ?></td>
                <td><?= View::e(number_format((float) $t['distance_km'], 2, ',', ' ')) ?> km</td>
                <td><progress max="<?= max(1, (int) $t['nb_etapes']) ?>" value="<?= (int) $t['nb_traitees'] ?>"></progress> <?= View::e($t['nb_traitees'] . '/' . $t['nb_etapes']) ?></td>
                <td><span class="badge t-<?= View::e($t['statut']) ?>"><?= View::e($statuts[$t['statut']]) ?></span></td>
            </tr>
        <?php endforeach ?>
        <?php if ($tournees === []): ?><tr><td colspan="7" class="discret">Aucune tournée.</td></tr><?php endif ?>
        </tbody>
    </table>
</section>
