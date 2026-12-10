<?php

use App\Core\Csrf;
use App\Core\Format;
use App\Core\View;
?>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>

<?php foreach ($equipes as $e): $id = (int) $e['id']; $coches = array_column($e['quartiers'], 'id'); ?>
<section class="bloc">
    <h2><?= View::e($e['nom']) ?>
        <span class="discret"><?= View::e(($e['vehicule'] ?: 'Véhicule non renseigné') . ' · ' . $e['capacite_signalements'] . ' étapes max') ?><?= $e['actif'] ? '' : ' · inactive' ?></span></h2>
    <p class="discret">Ce mois : <?= View::e($e['bilan']['ramasses']) ?> ramassé(s)
        · délai moyen <?= $e['bilan']['delai_secondes'] === null ? '–' : View::e(number_format($e['bilan']['delai_secondes'] / 86400, 1, ',', ' ') . ' j') ?>
        · <?= $e['bilan']['km'] === null ? '–' : View::e(number_format($e['bilan']['km'], 1, ',', ' ') . ' km') ?> par tournée</p>
    <p><?php foreach ($e['quartiers'] as $q): ?><span class="puce"><?= View::e($q['nom']) ?></span> <?php endforeach ?></p>

    <table>
        <thead><tr><th>Agent</th><th>Téléphone</th><th>Compte</th><th>Mot de passe</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($e['agents'] as $a): ?>
            <tr>
                <td><?= View::e(Format::nom($a['nom'], $a['prenoms'])) ?></td>
                <td><?= View::e($a['telephone']) ?></td>
                <td><span class="badge <?= $a['statut'] === 'actif' ? 's-ramasse' : 's-rejete' ?>"><?= $a['statut'] === 'actif' ? 'Actif' : 'Suspendu' ?></span></td>
                <td>
                    <form class="en-ligne" method="post" action="<?= View::url('/agents/' . $a['id'] . '/mot-de-passe') ?>">
                        <?= Csrf::champ() ?>
                        <input type="password" name="mot_de_passe" minlength="10" required autocomplete="new-password" placeholder="<?= $a['a_un_mot_de_passe'] ? ($a['doit_changer_mot_de_passe'] ? 'Provisoire' : 'Défini') : 'Aucun' ?>" aria-label="Nouveau mot de passe provisoire">
                        <button class="btn" type="submit">Définir</button>
                    </form>
                </td>
                <td>
                    <form method="post" action="<?= View::url('/agents/' . $a['id'] . '/statut') ?>">
                        <?= Csrf::champ() ?>
                        <input type="hidden" name="statut" value="<?= $a['statut'] === 'actif' ? 'suspendu' : 'actif' ?>">
                        <button class="btn<?= $a['statut'] === 'actif' ? ' danger' : '' ?>" type="submit"><?= $a['statut'] === 'actif' ? 'Suspendre' : 'Réactiver' ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if ($e['agents'] === []): ?><tr><td colspan="5" class="discret">Aucun agent.</td></tr><?php endif ?>
        </tbody>
    </table>

    <details>
        <summary>+ Ajouter un agent</summary>
        <form class="grille" method="post" action="<?= View::url("/equipes/$id/agents") ?>">
            <?= Csrf::champ() ?>
            <label>Nom<input name="nom" maxlength="80" required></label>
            <label>Prénoms<input name="prenoms" maxlength="120" required></label>
            <label>Téléphone<input name="telephone" inputmode="tel" maxlength="20" required placeholder="07 00 00 00 00"></label>
            <label>Mot de passe provisoire (10 caractères min.)<input type="password" name="mot_de_passe" minlength="10" required autocomplete="new-password"></label>
            <button class="btn plein" type="submit">Ajouter l'agent</button>
        </form>
    </details>
    <details>
        <summary>Modifier l'équipe et ses quartiers</summary>
        <form class="grille" method="post" action="<?= View::url("/equipes/$id") ?>">
            <?= Csrf::champ() ?>
            <label>Nom<input name="nom" maxlength="80" required value="<?= View::e($e['nom']) ?>"></label>
            <label>Véhicule<input name="vehicule" maxlength="80" value="<?= View::e($e['vehicule']) ?>"></label>
            <label>Étapes maximum<input type="number" name="capacite" min="1" max="100" required value="<?= (int) $e['capacite_signalements'] ?>"></label>
            <fieldset>
                <legend>Quartiers couverts</legend>
                <?php foreach ($e['choix'] as $q): ?>
                <label class="case"><input type="checkbox" name="quartiers[]" value="<?= (int) $q['id'] ?>"<?= in_array($q['id'], $coches, false) ? ' checked' : '' ?>> <?= View::e($q['nom']) ?></label>
                <?php endforeach ?>
            </fieldset>
            <label class="case"><input type="checkbox" name="actif" value="1"<?= $e['actif'] ? ' checked' : '' ?>> Équipe active</label>
            <button class="btn plein" type="submit">Enregistrer</button>
        </form>
    </details>
</section>
<?php endforeach ?>

<section class="bloc">
    <h2>Nouvelle équipe</h2>
    <form class="grille" method="post" action="<?= View::url('/equipes') ?>">
        <?= Csrf::champ() ?>
        <?php if ($communes !== []): ?>
        <label>Commune<select name="commune_id"><?php foreach ($communes as $c): ?><option value="<?= (int) $c['id'] ?>"><?= View::e($c['nom']) ?></option><?php endforeach ?></select></label>
        <?php endif ?>
        <label>Nom<input name="nom" maxlength="80" required></label>
        <label>Véhicule<input name="vehicule" maxlength="80"></label>
        <label>Étapes maximum<input type="number" name="capacite" min="1" max="100" required value="20"></label>
        <button class="btn plein" type="submit">Créer l'équipe</button>
    </form>
</section>
