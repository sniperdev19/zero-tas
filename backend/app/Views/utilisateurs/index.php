<?php

use App\Core\Csrf;
use App\Core\Format;
use App\Core\View;
use App\Models\Annuaire;
use App\Services\UtilisateurService;

$lien = static fn (array $change): string => View::url('/utilisateurs?' . http_build_query(
    array_filter($change + ['onglet' => $onglet, 'nom' => $recherche])
));
?>
<?php if ($erreur !== null): ?><p class="alerte" role="alert"><?= View::e($erreur) ?></p><?php endif ?>

<?php if ($edition !== null): $id = (int) $edition['id']; $habitant = $edition['role'] === 'habitant'; $moi = $id === (int) $utilisateur['id']; ?>
<section class="bloc">
    <h2><?= View::e(Format::nom($edition['nom'], $edition['prenoms'])) ?> · <?= View::e($edition['role_libelle']) ?>
        <a href="<?= $lien([]) ?>">Fermer</a></h2>
    <?php if (!$habitant): ?>
    <form class="grille" method="post" action="<?= View::url("/utilisateurs/$id") ?>">
        <?= Csrf::champ() ?>
        <label>Nom<input name="nom" maxlength="80" required value="<?= View::e($edition['nom']) ?>"></label>
        <label>Prénoms<input name="prenoms" maxlength="120" required value="<?= View::e($edition['prenoms']) ?>"></label>
        <label>Téléphone<input name="telephone" maxlength="20" required value="<?= View::e($edition['telephone']) ?>"></label>
        <?php if ($edition['role'] !== 'agent'): ?>
        <label>Email<input type="email" name="email" maxlength="150" required value="<?= View::e($edition['email']) ?>"></label>
        <?php endif ?>
        <?php if ($edition['role'] === 'superviseur'): ?>
        <label>Commune<select name="commune_id"><?php foreach ($communes as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $edition['commune_id'] ? ' selected' : '' ?>><?= View::e($c['nom']) ?></option><?php endforeach ?></select></label>
        <?php endif ?>
        <button class="btn plein" type="submit">Enregistrer</button>
    </form>
    <?php endif ?>
    <?php if ($moi): ?>
    <p class="discret">C'est votre compte : <a href="<?= View::url('/mot-de-passe') ?>">changer mon mot de passe</a>.</p>
    <?php else: ?>
    <?php if (!$habitant): ?>
    <form class="grille" method="post" action="<?= View::url("/utilisateurs/$id/mot-de-passe") ?>">
        <?= Csrf::champ() ?>
        <label>Mot de passe provisoire (10 caractères min.)<input type="password" name="mot_de_passe" minlength="10" required autocomplete="new-password"></label>
        <button class="btn" type="submit">Définir</button>
    </form>
    <?php endif ?>
    <form class="grille" method="post" action="<?= View::url("/utilisateurs/$id/statut") ?>">
        <?= Csrf::champ() ?>
        <input type="hidden" name="statut" value="<?= $edition['statut'] === 'actif' ? 'suspendu' : 'actif' ?>">
        <p class="discret"><?= $edition['statut'] === 'actif' ? 'La suspension ferme les sessions du compte.' : 'La réactivation remet à zéro le compteur de rejets (' . (int) $edition['nb_signalements_rejetes'] . ').' ?></p>
        <button class="btn<?= $edition['statut'] === 'actif' ? ' danger' : ' plein' ?>" type="submit"><?= $edition['statut'] === 'actif' ? 'Suspendre le compte' : 'Réactiver le compte' ?></button>
    </form>
    <?php endif ?>
</section>
<?php endif ?>

<div class="barre">
    <nav class="onglets" aria-label="Rôles">
        <?php foreach (Annuaire::ONGLETS as $cle => [$libelle]): ?>
        <a href="<?= $lien(['onglet' => $cle]) ?>"<?= $onglet === $cle ? ' class="actif" aria-current="page"' : '' ?>><?= View::e($libelle) ?> <b><?= View::e($nombres[$cle]) ?></b></a>
        <?php endforeach ?>
    </nav>
    <form class="filtres" action="<?= View::url('/utilisateurs') ?>">
        <input type="hidden" name="onglet" value="<?= View::e($onglet) ?>">
        <input type="search" name="nom" maxlength="80" value="<?= View::e($recherche) ?>" placeholder="Nom ou téléphone" aria-label="Nom ou téléphone">
        <button class="btn" type="submit">Chercher</button>
    </form>
</div>

<details class="bloc"<?= $erreur !== null && $edition === null ? ' open' : '' ?>>
    <summary>+ Créer un compte superviseur ou administrateur</summary>
    <form class="grille" method="post" action="<?= View::url('/utilisateurs') ?>">
        <?= Csrf::champ() ?>
        <label>Rôle<select name="role"><?php foreach (UtilisateurService::ROLES_CREABLES as $code => $libelle): ?><option value="<?= $code ?>"><?= View::e($libelle) ?></option><?php endforeach ?></select></label>
        <label>Commune (superviseur)<select name="commune_id"><?php foreach ($communes as $c): ?><option value="<?= (int) $c['id'] ?>"><?= View::e($c['nom']) ?></option><?php endforeach ?></select></label>
        <label>Nom<input name="nom" maxlength="80" required></label>
        <label>Prénoms<input name="prenoms" maxlength="120" required></label>
        <label>Téléphone<input name="telephone" inputmode="tel" maxlength="20" required placeholder="07 00 00 00 00"></label>
        <label>Email<input type="email" name="email" maxlength="150" required></label>
        <label>Mot de passe provisoire (10 caractères min.)<input type="password" name="mot_de_passe" minlength="10" required autocomplete="new-password"></label>
        <button class="btn plein" type="submit">Créer le compte</button>
    </form>
    <p class="discret">Les agents se créent depuis <a href="<?= View::url('/equipes') ?>">Équipes</a> ; les habitants s'inscrivent depuis l'application.</p>
</details>

<div class="tableau bloc sans-marge">
    <table>
        <thead><tr><th>Nom</th><th>Rôle</th><th>Téléphone</th><th>Email</th><th>Dernière connexion</th><th>Statut</th><th></th></tr></thead>
        <tbody>
        <?php if ($comptes === []): ?><tr><td colspan="7" class="discret">Aucun compte ne correspond.</td></tr><?php endif ?>
        <?php foreach ($comptes as $c): $detail = ['agent' => $c['equipe'], 'habitant' => $c['quartier'], 'superviseur' => $c['commune']][$c['role']] ?? null; ?>
        <tr>
            <td><strong><?= View::e(Format::nom($c['nom'], $c['prenoms'])) ?></strong></td>
            <td><?= View::e($c['role_libelle'] . ($detail === null ? '' : ' · ' . $detail)) ?></td>
            <td><?= View::e($c['telephone']) ?></td>
            <td class="discret"><?= View::e($c['email'] ?? '–') ?></td>
            <td class="discret"><?= $c['derniere_connexion'] === null ? 'Jamais' : View::e(Format::dateHeure($c['derniere_connexion'])) ?></td>
            <td><?php if ($c['statut'] === 'actif'): ?><span class="badge s-ramasse">Actif</span>
                <?php elseif ($c['role'] === 'habitant' && $c['nb_signalements_rejetes'] > 0): ?><span class="badge s-rejete">Suspendu (<?= (int) $c['nb_signalements_rejetes'] ?> rejets)</span>
                <?php else: ?><span class="badge neutre">Suspendu</span><?php endif ?></td>
            <td><a href="<?= $lien(['page' => $page, 'modifier' => $c['id']]) ?>">Modifier</a></td>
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

<p class="discret">Les habitants se connectent par code SMS : ils n'ont pas de mot de passe.</p>
