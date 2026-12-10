<?php

use App\Core\Csrf;
use App\Core\Format;
use App\Core\View;

$id = (int) $t['id'];
$statuts = [
    'brouillon' => 'Brouillon', 'planifiee' => 'Planifiée', 'en_cours' => 'En cours',
    'terminee' => 'Terminée', 'annulee' => 'Annulée',
];
$superviseur = $utilisateur['role'] === 'superviseur';
$noms = array_map(static fn (array $a): string => Format::nom($a['nom'], $a['prenoms']), array_filter($agents, static fn (array $a): bool => $a['statut'] === 'actif'));
$traitees = (int) $t['nb_traitees'];
?>
<p class="fil"><a href="<?= View::url('/tournees') ?>">Tournées</a> › <strong><?= View::e($t['reference']) ?></strong></p>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>

<section class="bloc resume">
    <p><strong><?= View::e($t['equipe']) ?></strong><span><?= View::e($t['vehicule'] ?: 'Véhicule non renseigné') ?></span></p>
    <p><strong><?= View::e(implode(', ', $noms) ?: 'Aucun agent') ?></strong><span>Agents</span></p>
    <p><strong><?= View::e(gmdate('d/m/Y', strtotime($t['date_prevue']))) ?></strong><span><?= $t['demarree_le'] === null ? 'Pas encore démarrée' : View::e('Démarrée le ' . Format::dateHeure($t['demarree_le'])) ?></span></p>
    <p><strong><?= View::e(number_format((float) $t['distance_km'], 2, ',', ' ')) ?> km</strong><span>Distance estimée</span></p>
    <p><span class="badge t-<?= View::e($t['statut']) ?>"><?= View::e($statuts[$t['statut']]) ?></span></p>
    <?php if ($superviseur): ?>
    <div class="actions">
        <?php if ($t['statut'] === 'brouillon'): ?>
        <form method="post" action="<?= View::url("/tournees/$id/planifier") ?>">
            <?= Csrf::champ() ?><button class="btn plein" type="submit">Planifier</button>
        </form>
        <?php endif ?>
        <?php if (in_array($t['statut'], ['brouillon', 'planifiee', 'en_cours'], true)): ?>
        <form method="post" action="<?= View::url("/tournees/$id/annuler") ?>">
            <?= Csrf::champ() ?><button class="btn danger" type="submit">Annuler la tournée</button>
        </form>
        <?php endif ?>
    </div>
    <?php endif ?>
</section>

<div class="colonnes">
    <section class="bloc sans-marge">
        <div class="carte grande" data-carte="tournee" data-trajet="<?= View::e(json_encode($trajet)) ?>"></div>
    </section>
    <section class="bloc">
        <h2>Étapes <span class="discret"><?= View::e("$traitees / {$t['nb_etapes']} traitées") ?></span></h2>
        <ol class="etapes">
            <?php foreach ($etapes as $e): ?>
            <li class="<?= View::e($e['etape_statut']) ?>">
                <b><?= (int) $e['ordre'] ?></b>
                <div>
                    <a href="<?= View::url('/signalements/' . $e['id']) ?>"><?= View::e($e['reference']) ?></a>
                    <span><?= View::e(($e['quartier'] ?? 'Hors zone') . ' · ' . $e['type_libelle'] . ' · ' . Format::TAILLES[$e['taille']]) ?></span>
                    <?php if ($e['etape_statut'] === 'fait'): ?>
                    <span class="ok">Ramassé · <?= View::e(Format::dateHeure($e['fait_le'])) ?></span>
                    <span class="vignettes">
                        <?php foreach (['avant', 'apres'] as $type): if (in_array($type, $e['photos'], true)): ?>
                        <a href="<?= View::url('/signalements/' . $e['id'] . '/photo?type=' . $type) ?>"><img src="<?= View::url('/signalements/' . $e['id'] . '/photo?type=' . $type) ?>" alt="Photo <?= $type === 'avant' ? 'avant' : 'après' ?>" width="72" height="54"></a>
                        <?php endif; endforeach ?>
                    </span>
                    <?php elseif ($e['etape_statut'] === 'impossible'): ?>
                    <span class="ko">Impossible : <?= View::e($e['motif']) ?></span>
                    <?php endif ?>
                </div>
            </li>
            <?php endforeach ?>
        </ol>
    </section>
</div>
