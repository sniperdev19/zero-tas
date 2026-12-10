<?php

use App\Core\Format;
use App\Core\View;
use App\Services\StatistiqueService;

$periode = ['du' => $du, 'au' => $au];
$jours = array_keys($s['jours']);
$nombreDeJours = count($jours);
// Courbes : 700 x 230 unites, 4 graduations entieres.
$max = max(4, ...array_column($s['jours'], 'signales'), ...array_column($s['jours'], 'ramasses'));
$max = (int) ceil($max / 4) * 4;
$x = static fn (int $i): float => round($nombreDeJours > 1 ? 34 + $i * 660 / ($nombreDeJours - 1) : 364, 1);
$y = static fn (int $v): float => round(200 - $v * 190 / $max, 1);
$courbe = static function (string $cle) use ($s, $x, $y): string {
    $points = [];
    foreach (array_values($s['jours']) as $i => $jour) {
        $points[] = $x($i) . ',' . $y($jour[$cle]);
    }

    return implode(' ', $points);
};
$total = array_sum(array_column($s['types'], 'nombre'));
$delaiMaximum = max(1, ...array_map(static fn ($q) => (float) $q['delai'], $s['quartiers']), ...[0]);
$avecDelai = array_filter($s['quartiers'], static fn ($q) => $q['delai'] !== null);
?>
<form class="filtres" action="<?= View::url('/statistiques') ?>">
    <label>Du <input type="date" name="du" value="<?= View::e($du) ?>"></label>
    <label>Au <input type="date" name="au" value="<?= View::e($au) ?>"></label>
    <button class="btn plein" type="submit">Afficher</button>
    <span class="discret">Signalements créés pendant la période (un an au plus).</span>
</form>

<div class="indicateurs">
    <article><h2>Signalés (<?= $nombreDeJours ?> j)</h2><strong><?= (int) $s['signales'] ?></strong>
        <p><?= $s['evolution'] === null ? 'Rien sur la période précédente' : sprintf('%+d %% vs période précédente', $s['evolution']) ?></p></article>
    <article><h2>Ramassés</h2><strong><?= (int) $s['ramasses'] ?></strong>
        <p><?= $s['taux'] === null ? 'Aucun signalement validé' : 'taux ' . $s['taux'] . ' % : ' . (int) $s['ramasses'] . ' sur ' . (int) $s['valides'] . ' validés' ?></p></article>
    <article><h2>Délai moyen</h2><strong><?= View::e(StatistiqueService::jours($s['delai_secondes'])) ?></strong><p>du signalement au ramassage</p></article>
    <article><h2>Rejetés / doublons</h2><strong><?= (int) $s['ecartes'] ?></strong>
        <p><?= $s['signales'] > 0 ? (int) round($s['ecartes'] * 100 / $s['signales']) . ' % des signalements' : '–' ?></p></article>
    <article><h2>Habitants actifs</h2><strong><?= (int) $s['habitants'] ?></strong><p>ont signalé au moins 1 fois</p></article>
</div>

<div class="colonnes">
    <section class="bloc">
        <h2>Signalés et ramassés par jour <span><span class="legende orange">Signalés</span><span class="legende vert">Ramassés</span></span></h2>
        <svg class="graphique courbes" viewBox="0 0 700 230" role="img" aria-label="Nombre de signalements et de ramassages par jour">
            <?php for ($i = 0; $i <= 4; $i++): $v = (int) ($max * $i / 4); ?>
            <line x1="34" x2="694" y1="<?= $y($v) ?>" y2="<?= $y($v) ?>"/>
            <text x="14" y="<?= $y($v) + 4 ?>"><?= $v ?></text>
            <?php endfor ?>
            <polyline class="l-signales" points="<?= $courbe('signales') ?>"/>
            <polyline class="l-ramasses" points="<?= $courbe('ramasses') ?>"/>
            <?php for ($i = 0; $i < $nombreDeJours; $i += max(1, (int) ceil($nombreDeJours / 7))): ?>
            <text x="<?= $x($i) ?>" y="222"><?= View::e(gmdate('d/m', strtotime($jours[$i] . ' UTC'))) ?></text>
            <?php endfor ?>
        </svg>
    </section>
    <section class="bloc">
        <h2>Par type de déchets</h2>
        <div class="anneau">
            <svg width="170" height="170" viewBox="0 0 42 42" role="img" aria-label="Répartition par type de déchets">
                <circle cx="21" cy="21" r="15.9155" fill="none" stroke="#eef0f3" stroke-width="5"/>
                <?php $cumul = 0.0; foreach ($s['types'] as $t): $part = $t['nombre'] * 100 / max(1, $total); ?>
                <circle cx="21" cy="21" r="15.9155" fill="none" stroke="<?= View::e($t['couleur_hex']) ?>" stroke-width="5" stroke-dasharray="<?= round($part, 3) ?> <?= round(100 - $part, 3) ?>" stroke-dashoffset="<?= round(25 - $cumul, 3) ?>"/>
                <?php $cumul += $part; endforeach ?>
                <text x="21" y="21.5" class="total"><?= (int) $total ?></text>
                <text x="21" y="26">signalements</text>
            </svg>
            <ul>
                <?php foreach ($s['types'] as $t): ?>
                <li><?= Format::pastille($t['couleur_hex']) ?> <?= View::e($t['libelle']) ?> <b><?= (int) $t['nombre'] ?></b></li>
                <?php endforeach ?>
                <?php if ($s['types'] === []): ?><li class="discret">Aucun signalement.</li><?php endif ?>
            </ul>
        </div>
    </section>
</div>

<div class="colonnes">
    <section class="bloc">
        <h2>Délai moyen de ramassage par quartier</h2>
        <?php foreach ($avecDelai as $q): $joursDelai = $q['delai'] / 86400; ?>
        <p class="jauge"><span><?= View::e($q['quartier']) ?></span>
            <progress class="<?= $joursDelai > 3 ? 'rouge' : ($joursDelai > 2 ? 'orange' : 'vert') ?>" max="<?= View::e($delaiMaximum) ?>" value="<?= View::e((float) $q['delai']) ?>"></progress>
            <strong><?= View::e(StatistiqueService::jours((float) $q['delai'])) ?></strong></p>
        <?php endforeach ?>
        <?php if ($avecDelai === []): ?><p class="discret">Aucun ramassage sur la période.</p><?php endif ?>
    </section>
    <section class="bloc">
        <h2>Exports</h2>
        <?php foreach ([
            'signalements' => ['Signalements (CSV)', 'sans nom ni téléphone des habitants'],
            'tournees' => ['Tournées et étapes (CSV)', "avec motifs d'impossibilité, par date prévue"],
            'quartiers' => ['Synthèse par quartier (CSV)', 'taux, délais, volumes'],
        ] as $type => [$libelle, $detail]): ?>
        <a class="export" href="<?= View::url('/statistiques/export.csv?' . http_build_query(['type' => $type] + $periode)) ?>" download>
            <strong><?= View::e($libelle) ?></strong><span><?= View::e($detail) ?></span></a>
        <?php endforeach ?>
    </section>
</div>
