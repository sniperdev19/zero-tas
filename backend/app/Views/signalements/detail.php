<?php

use App\Core\Csrf;
use App\Core\Format;
use App\Core\View;

$id = (int) $s['id'];
$evenements = [
    'en_attente' => 'Signalement envoyé', 'valide' => 'Validé', 'assigne' => 'Ajouté à une tournée',
    'ramasse' => 'Ramassé', 'rejete' => 'Rejeté', 'doublon' => 'Marqué comme doublon',
    'impossible' => 'Ramassage reporté', 'confirmation' => 'Confirmé « toujours là »',
];
$niveau = Format::priorite((int) $s['score_priorite']);
$points = array_map(static fn (array $v): array => [
    'lat' => (float) $v['latitude'], 'lng' => (float) $v['longitude'], 'reference' => $v['reference'],
], $voisins);
?>
<p class="fil"><a href="<?= View::url('/signalements') ?>">Signalements</a> › <strong><?= View::e($s['reference']) ?></strong></p>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>

<div class="fiche">
    <div>
        <figure class="bloc photo">
            <img src="<?= View::url("/signalements/$id/photo") ?>" alt="Photo du tas signalé">
            <figcaption>Photo de l'habitant · <?= View::e(Format::dateHeure($s['cree_le'])) ?></figcaption>
        </figure>
        <section class="bloc">
            <h2>Informations <span class="puce"><?= Format::pastille($s['couleur_hex']) ?> <?= View::e($s['type_libelle']) ?></span></h2>
            <dl class="details">
                <dt>Quartier</dt><dd><?= $s['quartier'] === null ? 'Hors zone' : View::e($s['quartier'] . ' (déduit du GPS)') ?></dd>
                <dt>Repère</dt><dd><?= View::e($s['repere'] ?: '–') ?></dd>
                <dt>Position</dt><dd><?= View::e($s['latitude'] . ', ' . $s['longitude']) ?><?= $s['precision_m'] === null ? '' : View::e(' · ± ' . $s['precision_m'] . ' m') ?></dd>
                <dt>Taille</dt><dd><?= View::e(Format::TAILLES[$s['taille']]) ?></dd>
                <dt>Signalé par</dt><dd><?= View::e(Format::nom($auteur['nom'], $auteur['prenoms']) . ' · ' . $nbAuteur . ' signalement(s), ' . $auteur['nb_signalements_rejetes'] . ' rejet(s)') ?><?= $auteur['statut'] === 'actif' ? '' : ' · compte suspendu' ?></dd>
            </dl>
            <?php if ($s['commentaire']): ?><blockquote>« <?= View::e($s['commentaire']) ?> »</blockquote><?php endif ?>
        </section>
    </div>

    <div>
        <section class="bloc">
            <h2>Décision <span class="badge s-<?= View::e($s['statut']) ?>"><?= View::e(Format::STATUTS[$s['statut']]) ?></span></h2>
            <div class="priorite-detail <?= $niveau ?>">
                <strong><?= View::e($s['score_priorite']) ?></strong>
                <p><b>Priorité <?= $niveau ?></b>
                    <span><?= View::e("{$s['type_libelle']} {$score['type']} + taille {$score['taille']} + confirmations {$score['confirmations']} + ancienneté {$score['anciennete']}") ?></span></p>
            </div>

            <?php if ($s['statut'] !== 'en_attente'): ?>
                <?php if ($s['motif_rejet']): ?><p>Motif : <?= View::e($s['motif_rejet']) ?></p><?php endif ?>
                <?php if ($origine !== null): ?><p>Rattaché à <a href="<?= View::url('/signalements/' . $origine['id']) ?>"><?= View::e($origine['reference']) ?></a></p><?php endif ?>
                <?php if ($s['statut'] === 'impossible' && $utilisateur['role'] === 'superviseur'): ?>
                <form method="post" action="<?= View::url("/signalements/$id/revalider") ?>">
                    <?= Csrf::champ() ?>
                    <button class="btn plein large" type="submit">Remettre en « Validé » pour replanifier</button>
                </form>
                <?php else: ?>
                <p class="discret">Ce signalement a déjà été traité.</p>
                <?php endif ?>
            <?php elseif ($utilisateur['role'] !== 'superviseur'): ?>
                <p class="discret">La décision revient au superviseur de la commune.</p>
            <?php else: ?>
                <form method="post" action="<?= View::url("/signalements/$id/valider") ?>">
                    <?= Csrf::champ() ?>
                    <button class="btn plein large" type="submit">✓ Valider</button>
                </form>
                <form method="post" action="<?= View::url("/signalements/$id/rejeter") ?>">
                    <?= Csrf::champ() ?>
                    <label for="motif">Motif (obligatoire pour un rejet)</label>
                    <textarea id="motif" name="motif" rows="2" maxlength="255" required placeholder="Ex. photo floue, hors zone, pas un tas d'ordures…"><?= View::e($saisie['motif']) ?></textarea>
                    <button class="btn danger large" type="submit">✕ Rejeter</button>
                </form>
                <form method="post" action="<?= View::url("/signalements/$id/doublon") ?>">
                    <?= Csrf::champ() ?>
                    <label for="reference">Doublon de (référence)</label>
                    <input id="reference" name="reference" list="voisins" maxlength="20" required placeholder="SIG-AAAA-NNNNN" value="<?= View::e($saisie['reference']) ?>">
                    <datalist id="voisins"><?php foreach ($voisins as $v): ?><option value="<?= View::e($v['reference']) ?>"><?php endforeach ?></datalist>
                    <button class="btn large" type="submit">Marquer comme doublon</button>
                </form>
            <?php endif ?>
        </section>

        <section class="bloc sans-marge">
            <div class="carte apercu" data-carte="detail" data-lat="<?= View::e($s['latitude']) ?>" data-lng="<?= View::e($s['longitude']) ?>"
                 data-couleur="<?= View::e($s['couleur_hex']) ?>" data-rayon="<?= View::e($rayon) ?>"
                 data-voisins="<?= View::e(json_encode($points)) ?>"></div>
            <?php foreach ($voisins as $v): ?>
            <p class="voisin">À <?= (int) round($v['distance_m']) ?> m : <a href="<?= View::url('/signalements/' . $v['id']) ?>"><?= View::e($v['reference']) ?></a>
                <span class="badge s-<?= View::e($v['statut']) ?>"><?= View::e(Format::STATUTS[$v['statut']]) ?></span></p>
            <?php endforeach ?>
        </section>

        <section class="bloc">
            <h2>Historique</h2>
            <ol class="historique">
                <?php foreach ($journal as $h): ?>
                <li class="s-<?= View::e($h['statut']) ?>"><strong><?= View::e($evenements[$h['statut']] ?? $h['statut']) ?></strong>
                    <span><?= View::e(Format::nom($h['nom'], $h['prenoms']) . ' · ' . Format::dateHeure($h['cree_le'])) ?></span>
                    <?php if ($h['commentaire']): ?><span><?= View::e($h['commentaire']) ?></span><?php endif ?></li>
                <?php endforeach ?>
            </ol>
        </section>
    </div>
</div>
