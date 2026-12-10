<?php

use App\Core\Format;
use App\Core\View;
use App\Services\StatistiqueService;

$delai = $mois['delai_secondes'] === null ? '–' : number_format($mois['delai_secondes'] / 86400, 1, ',', ' ') . ' j';
$barres = array_slice($quartiers, 0, 8);
$maximum = max(1, ...array_column($barres, 'signales') ?: [1]);
$avecTaux = array_filter($quartiers, static fn ($q) => $q['valides'] > 0);
usort($avecTaux, static fn ($a, $b) => StatistiqueService::taux($a) <=> StatistiqueService::taux($b));
?>
<section class="indicateurs">
    <article><h2>Signalés ce mois</h2><strong><?= View::e($mois['signales']) ?></strong>
        <p><?= $evolution === null ? 'pas de comparaison' : View::e(($evolution > 0 ? '+' : '') . $evolution . ' % vs mois dernier') ?></p></article>
    <article><h2>En attente de validation</h2><strong><?= View::e($enAttente) ?></strong>
        <p>dont <?= View::e($enRetard) ?> depuis + de 48 h</p></article>
    <article><h2>Ramassés</h2><strong><?= View::e($mois['ramasses']) ?></strong>
        <p>sur <?= View::e($mois['signales']) ?> signalés</p></article>
    <article><h2>Taux de ramassage</h2><strong><?= $taux === null ? '–' : View::e($taux . ' %') ?></strong>
        <p>sur <?= View::e($mois['valides']) ?> validés</p></article>
    <article><h2>Délai moyen</h2><strong><?= View::e($delai) ?></strong>
        <p>signalement → ramassage</p></article>
</section>

<div class="colonnes">
    <section class="bloc">
        <h2>Signalements par quartier <small><span class="legende orange">Signalés</span> <span class="legende vert">Ramassés</span></small></h2>
        <svg class="graphique" viewBox="0 0 640 250" role="img" aria-label="Signalés et ramassés par quartier ce mois">
            <?php foreach ($barres as $i => $q):
                $x = $i * 80 + 14;
                $h1 = (int) round($q['signales'] * 200 / $maximum);
                $h2 = (int) round($q['ramasses'] * 200 / $maximum); ?>
            <rect class="b-signales" x="<?= $x ?>" y="<?= 215 - $h1 ?>" width="24" height="<?= $h1 ?>" rx="4"><title><?= View::e($q['signales']) ?> signalé(s)</title></rect>
            <rect class="b-ramasses" x="<?= $x + 28 ?>" y="<?= 215 - $h2 ?>" width="24" height="<?= $h2 ?>" rx="4"><title><?= View::e($q['ramasses']) ?> ramassé(s)</title></rect>
            <text x="<?= $x + 26 ?>" y="236"><?= View::e(mb_strimwidth($q['nom'], 0, 11, '…')) ?></text>
            <?php endforeach ?>
        </svg>
    </section>
    <section class="bloc sans-marge">
        <h2>Carte en direct <a href="<?= View::url('/carte') ?>">Ouvrir la carte →</a></h2>
        <div class="carte apercu" data-carte="apercu" data-source="<?= View::url('/carte/donnees') ?>"></div>
    </section>
</div>

<div class="colonnes egales">
    <section class="bloc">
        <h2>À valider en priorité <a href="<?= View::url('/signalements?onglet=en_attente') ?>">Tout voir (<?= View::e($enAttente) ?>)</a></h2>
        <?php if ($aValider === []): ?><p class="discret">Rien à valider pour le moment.</p><?php endif ?>
        <?php foreach ($aValider as $s): ?>
        <div class="ligne-sig">
            <img src="<?= View::url('/signalements/' . $s['id'] . '/photo') ?>" alt="" width="46" height="46" loading="lazy">
            <p><strong><?= View::e($s['reference'] . ' · ' . ($s['quartier'] ?? 'Hors zone')) ?></strong>
                <span><?= View::e($s['type_libelle'] . ' · ' . Format::ilYA($s['cree_le'])) ?></span></p>
            <span class="score <?= Format::priorite((int) $s['score_priorite']) ?>"><?= View::e($s['score_priorite']) ?></span>
            <a class="btn plein" href="<?= View::url('/signalements/' . $s['id']) ?>">Voir</a>
        </div>
        <?php endforeach ?>
    </section>
    <section class="bloc">
        <h2>Taux de ramassage par quartier</h2>
        <?php if ($avecTaux === []): ?><p class="discret">Aucun signalement validé ce mois.</p><?php endif ?>
        <?php foreach ($avecTaux as $q): $t = StatistiqueService::taux($q); $niveau = $t < 60 ? 'rouge' : ($t <= 75 ? 'orange' : 'vert'); ?>
        <p class="jauge"><span><?= View::e($q['nom']) ?></span>
            <progress class="<?= $niveau ?>" max="100" value="<?= $t ?>"></progress>
            <strong><?= $t ?> %</strong></p>
        <?php endforeach ?>
    </section>
</div>
