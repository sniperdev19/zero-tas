# Base de données — Zéro Tas

> Dictionnaire **généré automatiquement** à partir de `zero_tas.sql` (MariaDB 10.11.14) le 10/12/2026.
> Ne pas modifier ce fichier à la main : modifier le `.sql`, recharger la base, puis relancer le script de génération.
> Exception du 10/12/2026 (migration `20261210_1200`) : le script de génération n'est pas dans le dépôt, la colonne `utilisateurs.doit_changer_mot_de_passe` et les paramètres du dépôt ont été ajoutés à la main.

## Vue d'ensemble

19 tables, moteur InnoDB, encodage `utf8mb4_unicode_ci`.

| Table | Rôle |
|---|---|
| `roles` | Rôles des utilisateurs et canaux d'accès autorisés |
| `communes` | Communes couvertes par le service de propreté |
| `quartiers` | Quartiers d'une commune, avec contour pour le rattachement GPS |
| `types_dechets` | Types de déchets et poids dans le calcul de priorité |
| `parametres` | Paramètres fonctionnels (délais, rayons, plafonds) |
| `equipes` | Équipes de ramassage |
| `equipe_quartiers` | Affectation des quartiers aux équipes |
| `utilisateurs` | Comptes de tous les acteurs |
| `codes_otp` | Codes SMS à usage unique |
| `jetons_api` | Jetons Bearer de l'application mobile |
| `appareils_push` | Jetons de notification push |
| `signalements` | Signalements de tas d'ordures |
| `signalement_photos` | Photos avant / après |
| `signalement_confirmations` | Un habitant confirme une seule fois un signalement |
| `historique_statuts` | Suivi des statuts d'un signalement |
| `tournees` | Tournées de ramassage |
| `tournee_etapes` | Étapes ordonnées d'une tournée |
| `notifications` | Notifications aux utilisateurs |
| `journal_audit` | Journal d'audit (insertion seule) |

## Relations principales

```
communes 1──n quartiers            communes 1──n equipes
equipes  n──n quartiers  (equipe_quartiers)
roles    1──n utilisateurs         equipes 1──n utilisateurs (agents)
utilisateurs(habitant) 1──n signalements n──1 quartiers
signalements 1──n signalement_photos (avant / après)
signalements n──n utilisateurs     (signalement_confirmations)
signalements 1──n historique_statuts
equipes 1──n tournees 1──n tournee_etapes n──1 signalements
utilisateurs 1──n notifications, jetons_api, appareils_push
journal_audit : insertion seule (triggers)
```

## Règles d'intégrité

- Un signalement appartient toujours à un habitant et à un type de déchets ; son quartier est déduit de la position (NULL si hors zone couverte).
- Un habitant ne confirme qu'une fois un même signalement (clé primaire `signalement_id, habitant_id`).
- Une tournée ne contient pas deux fois le même signalement, et deux étapes ne partagent pas le même ordre.
- Un signalement ne peut être dans deux tournées actives (`planifiee` ou `en_cours`) : règle vérifiée par le service `TourneeService` (non exprimable en contrainte SQL simple).
- Le statut d'un signalement ne change que par `SignalementService::changerStatut()`, qui écrit `historique_statuts` et `journal_audit` dans la même transaction.
- Les suppressions d'utilisateurs sont logiques (`statut = 'supprime'`) pour conserver l'historique.
- Trigger `trg_audit_no_update` (BEFORE UPDATE sur `journal_audit`) : bloque toute modification ou suppression du journal d'audit.
- Trigger `trg_audit_no_delete` (BEFORE DELETE sur `journal_audit`) : bloque toute modification ou suppression du journal d'audit.

## Dictionnaire des tables

### `roles`

Rôles des utilisateurs et canaux d'accès autorisés.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | tinyint(3) unsigned | non |  | PK · auto | Identifiant du rôle |
| `code` | varchar(20) | non |  |  | Code technique : habitant, agent, superviseur, admin |
| `libelle` | varchar(50) | non |  |  | Libellé affiché |
| `acces_web` | tinyint(1) | non | 0 |  | 1 si le rôle peut se connecter au back-office web |
| `acces_mobile` | tinyint(1) | non | 0 |  | 1 si le rôle peut utiliser l'application mobile |

Contraintes d'unicité : uq_roles_code (code).

### `communes`

Communes couvertes par le service de propreté.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | smallint(5) unsigned | non |  | PK · auto | Identifiant de la commune |
| `nom` | varchar(80) | non |  |  | Nom de la commune |
| `actif` | tinyint(1) | non | 1 |  | 1 si la commune est couverte |
| `cree_le` | datetime | non | current_timestamp() |  | Date de création |

Contraintes d'unicité : uq_communes_nom (nom).

### `quartiers`

Quartiers d'une commune, avec contour pour le rattachement GPS.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | int(10) unsigned | non |  | PK · auto | Identifiant du quartier |
| `commune_id` | smallint(5) unsigned | non |  | FK → `communes.id` | Commune du quartier |
| `nom` | varchar(80) | non |  |  | Nom du quartier |
| `centre_lat` | decimal(9,6) | non |  |  | Latitude du centre (affichage carte) |
| `centre_lng` | decimal(9,6) | non |  |  | Longitude du centre (affichage carte) |
| `contour_geojson` | longtext | oui |  |  | Polygone du quartier au format GeoJSON (point-dans-polygone) |
| `actif` | tinyint(1) | non | 1 |  | 1 si le quartier est actif |
| `cree_le` | datetime | non | current_timestamp() |  | Date de création |

Contraintes d'unicité : uq_quartiers_commune_nom (commune_id,nom).

### `types_dechets`

Types de déchets et poids dans le calcul de priorité.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | tinyint(3) unsigned | non |  | PK · auto | Identifiant du type |
| `code` | varchar(30) | non |  |  | Code technique |
| `libelle` | varchar(60) | non |  |  | Libellé affiché dans l'application |
| `poids_priorite` | tinyint(3) unsigned | non | 10 |  | Points ajoutés au score de priorité |
| `couleur_hex` | char(7) | non | #00965A |  | Couleur du marqueur sur la carte |
| `actif` | tinyint(1) | non | 1 |  | 1 si proposé à la saisie |

Contraintes d'unicité : uq_types_code (code).

### `parametres`

Paramètres fonctionnels (délais, rayons, plafonds).

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `cle` | varchar(60) | non |  | PK | Clé du paramètre |
| `valeur` | varchar(255) | non |  |  | Valeur (texte, nombre ou JSON court) |
| `description` | varchar(255) | non |  |  | À quoi sert le paramètre |
| `modifie_le` | datetime | non | current_timestamp() |  | Dernière modification |

Dépôt des véhicules (départ et retour des tournées) : `depot_libelle`, `depot_lat`, `depot_lng`.

### `equipes`

Équipes de ramassage.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | int(10) unsigned | non |  | PK · auto | Identifiant de l'équipe |
| `commune_id` | smallint(5) unsigned | non |  | FK → `communes.id` | Commune d'intervention |
| `nom` | varchar(80) | non |  |  | Nom de l'équipe (ex. Équipe Nord) |
| `vehicule` | varchar(80) | oui |  |  | Véhicule utilisé (ex. Camion benne 12 m³) |
| `capacite_signalements` | smallint(5) unsigned | non | 20 |  | Nombre maximum d'étapes par tournée |
| `actif` | tinyint(1) | non | 1 |  | 1 si l'équipe est active |
| `cree_le` | datetime | non | current_timestamp() |  | Date de création |

Contraintes d'unicité : uq_equipes_nom (commune_id,nom).

### `equipe_quartiers`

Affectation des quartiers aux équipes.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `equipe_id` | int(10) unsigned | non |  | PK · FK → `equipes.id` (CASCADE) | Équipe |
| `quartier_id` | int(10) unsigned | non |  | PK · FK → `quartiers.id` (CASCADE) | Quartier couvert |

### `utilisateurs`

Comptes de tous les acteurs.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | int(10) unsigned | non |  | PK · auto | Identifiant de l'utilisateur |
| `role_id` | tinyint(3) unsigned | non |  | FK → `roles.id` | Rôle |
| `nom` | varchar(80) | non |  |  | Nom |
| `prenoms` | varchar(120) | non |  |  | Prénoms |
| `telephone` | varchar(20) | non |  |  | Numéro au format +225XXXXXXXXXX (identifiant de connexion mobile) |
| `email` | varchar(150) | oui |  |  | Email (obligatoire pour superviseur et admin) |
| `mot_de_passe` | varchar(255) | oui |  |  | Hachage Argon2id/bcrypt — NULL pour les habitants (connexion par code SMS) |
| `doit_changer_mot_de_passe` | tinyint(1) | non | 0 |  | 1 si le mot de passe doit être changé à la prochaine connexion |
| `quartier_id` | int(10) unsigned | oui |  | FK → `quartiers.id` (SET NULL) | Quartier de résidence déclaré (habitant) |
| `equipe_id` | int(10) unsigned | oui |  | FK → `equipes.id` (SET NULL) | Équipe de l'agent |
| `commune_id` | smallint(5) unsigned | oui |  | FK → `communes.id` (SET NULL) | Commune gérée (superviseur) |
| `statut` | enum('actif','suspendu','supprime') | non | actif |  | État du compte |
| `nb_signalements_rejetes` | smallint(5) unsigned | non | 0 |  | Compteur de faux signalements (anti-abus) |
| `echecs_connexion` | tinyint(3) unsigned | non | 0 |  | Échecs consécutifs de connexion |
| `verrouille_jusqua` | datetime | oui |  |  | Compte verrouillé jusqu'à cette date |
| `derniere_connexion` | datetime | oui |  |  | Date de dernière connexion |
| `consentement_le` | datetime | oui |  |  | Date d'acceptation des conditions et de la politique de données |
| `cree_le` | datetime | non | current_timestamp() |  | Date de création |
| `modifie_le` | datetime | non | current_timestamp() |  | Dernière modification |

Contraintes d'unicité : uq_utilisateurs_email (email), uq_utilisateurs_tel (telephone).

### `codes_otp`

Codes SMS à usage unique.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | bigint(20) unsigned | non |  | PK · auto | Identifiant |
| `telephone` | varchar(20) | non |  |  | Numéro destinataire |
| `code_hash` | varchar(255) | non |  |  | Hachage du code à 6 chiffres (jamais le code en clair) |
| `objet` | enum('connexion','reinitialisation') | non | connexion |  | Usage du code |
| `essais` | tinyint(3) unsigned | non | 0 |  | Nombre d'essais (5 maximum) |
| `expire_le` | datetime | non |  |  | Expiration (5 minutes après l'envoi) |
| `utilise_le` | datetime | oui |  |  | Date d'utilisation |
| `ip` | varchar(45) | oui |  |  | Adresse IP de la demande |
| `cree_le` | datetime | non | current_timestamp() |  | Date d'envoi |

### `jetons_api`

Jetons Bearer de l'application mobile.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | bigint(20) unsigned | non |  | PK · auto | Identifiant |
| `utilisateur_id` | int(10) unsigned | non |  | FK → `utilisateurs.id` (CASCADE) | Propriétaire du jeton |
| `jeton_hash` | char(64) | non |  |  | SHA-256 du jeton (le jeton n'est jamais stocké en clair) |
| `appareil` | varchar(120) | oui |  |  | Description de l'appareil |
| `expire_le` | datetime | non |  |  | Expiration (30 jours glissants) |
| `revoque_le` | datetime | oui |  |  | Date de révocation (déconnexion) |
| `derniere_utilisation` | datetime | oui |  |  | Dernier appel |
| `cree_le` | datetime | non | current_timestamp() |  | Date de création |

Contraintes d'unicité : uq_jetons_hash (jeton_hash).

### `appareils_push`

Jetons de notification push.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | bigint(20) unsigned | non |  | PK · auto | Identifiant |
| `utilisateur_id` | int(10) unsigned | non |  | FK → `utilisateurs.id` (CASCADE) | Utilisateur |
| `jeton_push` | varchar(255) | non |  |  | Jeton Expo / FCM |
| `plateforme` | enum('android','ios') | non |  |  | Système |
| `actif` | tinyint(1) | non | 1 |  | 1 si le jeton est valide |
| `cree_le` | datetime | non | current_timestamp() |  | Date d'enregistrement |

Contraintes d'unicité : uq_push_jeton (jeton_push).

### `signalements`

Signalements de tas d'ordures.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | int(10) unsigned | non |  | PK · auto | Identifiant |
| `reference` | varchar(20) | non |  |  | Référence lisible SIG-AAAA-NNNNN |
| `habitant_id` | int(10) unsigned | non |  | FK → `utilisateurs.id` | Auteur du signalement |
| `quartier_id` | int(10) unsigned | oui |  | FK → `quartiers.id` (SET NULL) | Quartier déduit de la position (NULL si hors zone) |
| `type_dechet_id` | tinyint(3) unsigned | non |  | FK → `types_dechets.id` | Type de déchets |
| `latitude` | decimal(9,6) | non |  |  | Latitude GPS |
| `longitude` | decimal(9,6) | non |  |  | Longitude GPS |
| `precision_m` | smallint(5) unsigned | oui |  |  | Précision GPS annoncée par le téléphone (mètres) |
| `repere` | varchar(150) | oui |  |  | Repère saisi (ex. derrière le marché) |
| `commentaire` | varchar(500) | oui |  |  | Commentaire libre |
| `taille` | enum('petit','moyen','gros') | non | moyen |  | Taille estimée du tas |
| `statut` | enum('en_attente','valide','assigne','ramasse','rejete','doublon','impossible') | non | en_attente |  | Statut (voir architecture.md §6) |
| `score_priorite` | smallint(5) unsigned | non | 0 |  | Score recalculé chaque nuit et à chaque confirmation |
| `nb_confirmations` | smallint(5) unsigned | non | 0 |  | Nombre d'habitants qui confirment « toujours là » |
| `doublon_de_id` | int(10) unsigned | oui |  | FK → `signalements.id` (SET NULL) | Signalement principal si celui-ci est un doublon |
| `motif_rejet` | varchar(255) | oui |  |  | Motif de rejet ou d'impossibilité |
| `valide_par` | int(10) unsigned | oui |  | FK → `utilisateurs.id` (SET NULL) | Superviseur qui a validé ou rejeté |
| `valide_le` | datetime | oui |  |  | Date de validation |
| `ramasse_par` | int(10) unsigned | oui |  | FK → `utilisateurs.id` (SET NULL) | Agent qui a confirmé le ramassage |
| `ramasse_le` | datetime | oui |  |  | Date du ramassage |
| `cree_le` | datetime | non | current_timestamp() |  | Date du signalement |
| `modifie_le` | datetime | non | current_timestamp() |  | Dernière modification |

Contraintes d'unicité : uq_signalements_ref (reference).

### `signalement_photos`

Photos avant / après.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | int(10) unsigned | non |  | PK · auto | Identifiant |
| `signalement_id` | int(10) unsigned | non |  | FK → `signalements.id` (CASCADE) | Signalement |
| `type_photo` | enum('avant','apres') | non |  |  | Avant = constat, après = preuve de ramassage |
| `chemin` | varchar(255) | non |  |  | Chemin du fichier hors du dossier public (nom aléatoire) |
| `mime` | varchar(30) | non |  |  | Type MIME vérifié (image/jpeg, image/png, image/webp) |
| `taille_octets` | int(10) unsigned | non |  |  | Taille après compression |
| `ajoute_par` | int(10) unsigned | non |  | FK → `utilisateurs.id` | Auteur de la photo |
| `cree_le` | datetime | non | current_timestamp() |  | Date d'ajout |

### `signalement_confirmations`

Un habitant confirme une seule fois un signalement.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `signalement_id` | int(10) unsigned | non |  | PK · FK → `signalements.id` (CASCADE) | Signalement confirmé |
| `habitant_id` | int(10) unsigned | non |  | PK · FK → `utilisateurs.id` (CASCADE) | Habitant qui confirme |
| `cree_le` | datetime | non | current_timestamp() |  | Date de confirmation |

### `historique_statuts`

Suivi des statuts d'un signalement.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | bigint(20) unsigned | non |  | PK · auto | Identifiant |
| `signalement_id` | int(10) unsigned | non |  | FK → `signalements.id` (CASCADE) | Signalement |
| `ancien_statut` | varchar(20) | oui |  |  | Statut avant (NULL à la création) |
| `nouveau_statut` | varchar(20) | non |  |  | Statut après |
| `auteur_id` | int(10) unsigned | oui |  | FK → `utilisateurs.id` (SET NULL) | Auteur du changement (NULL = système) |
| `commentaire` | varchar(255) | oui |  |  | Motif ou précision |
| `cree_le` | datetime | non | current_timestamp() |  | Date du changement |

### `tournees`

Tournées de ramassage.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | int(10) unsigned | non |  | PK · auto | Identifiant |
| `reference` | varchar(20) | non |  |  | Référence TRN-AAAA-NNNN |
| `equipe_id` | int(10) unsigned | non |  | FK → `equipes.id` | Équipe qui réalise la tournée |
| `date_prevue` | date | non |  |  | Jour de la tournée |
| `depart_lat` | decimal(9,6) | non |  |  | Point de départ (dépôt) — latitude |
| `depart_lng` | decimal(9,6) | non |  |  | Point de départ (dépôt) — longitude |
| `statut` | enum('brouillon','planifiee','en_cours','terminee','annulee') | non | brouillon |  | Statut de la tournée |
| `distance_km` | decimal(6,2) | oui |  |  | Distance estimée de l'itinéraire optimisé |
| `cree_par` | int(10) unsigned | non |  | FK → `utilisateurs.id` | Superviseur qui a créé la tournée |
| `demarree_le` | datetime | oui |  |  | Début réel |
| `terminee_le` | datetime | oui |  |  | Fin réelle |
| `cree_le` | datetime | non | current_timestamp() |  | Date de création |

Contraintes d'unicité : uq_tournees_ref (reference).

### `tournee_etapes`

Étapes ordonnées d'une tournée.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | int(10) unsigned | non |  | PK · auto | Identifiant |
| `tournee_id` | int(10) unsigned | non |  | FK → `tournees.id` (CASCADE) | Tournée |
| `signalement_id` | int(10) unsigned | non |  | FK → `signalements.id` | Signalement à ramasser |
| `ordre` | smallint(5) unsigned | non |  |  | Position dans l'itinéraire (1 = premier) |
| `statut` | enum('a_faire','fait','impossible') | non | a_faire |  | État de l'étape |
| `motif` | varchar(255) | oui |  |  | Motif si impossible (accès bloqué, tas trop gros…) |
| `fait_le` | datetime | oui |  |  | Date de traitement |

Contraintes d'unicité : uq_etape_ordre (tournee_id,ordre), uq_etape_sig (tournee_id,signalement_id).

### `notifications`

Notifications aux utilisateurs.

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | bigint(20) unsigned | non |  | PK · auto | Identifiant |
| `utilisateur_id` | int(10) unsigned | non |  | FK → `utilisateurs.id` (CASCADE) | Destinataire |
| `signalement_id` | int(10) unsigned | oui |  | FK → `signalements.id` (SET NULL) | Signalement concerné |
| `canal` | enum('push','sms','interne') | non | push |  | Canal d'envoi |
| `titre` | varchar(100) | non |  |  | Titre |
| `message` | varchar(255) | non |  |  | Texte |
| `envoye` | tinyint(1) | non | 0 |  | 1 si l'envoi a réussi |
| `lu_le` | datetime | oui |  |  | Date de lecture |
| `cree_le` | datetime | non | current_timestamp() |  | Date de création |

### `journal_audit`

Journal d'audit (insertion seule).

| Colonne | Type | Null | Défaut | Clé | Description |
|---|---|---|---|---|---|
| `id` | bigint(20) unsigned | non |  | PK · auto | Identifiant |
| `utilisateur_id` | int(10) unsigned | oui |  |  | Auteur (NULL = système / cron) |
| `action` | varchar(60) | non |  |  | Code de l'action (ex. signalement.valider) |
| `entite` | varchar(40) | non |  |  | Table concernée |
| `entite_id` | varchar(40) | oui |  |  | Identifiant de la ligne concernée |
| `ancienne_valeur` | longtext | oui |  |  | Valeurs avant |
| `nouvelle_valeur` | longtext | oui |  |  | Valeurs après |
| `ip` | varchar(45) | oui |  |  | Adresse IP |
| `user_agent` | varchar(255) | oui |  |  | Navigateur ou appareil |
| `cree_le` | datetime | non | current_timestamp() |  | Date de l'action |
