-- =====================================================================
-- Zéro Tas (nom provisoire) — Application de signalement des tas d'ordures
-- Script MySQL 8 / MariaDB 10.6+  —  encodage utf8mb4
-- Projet #1 de la série « 50 projets » (@sniper.dev) — v1
-- Voir base-de-donnees.md (dictionnaire généré à partir de ce fichier)
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS zero_tas
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE zero_tas;

-- ---------------------------------------------------------------------
-- 1. Référentiels
-- ---------------------------------------------------------------------

-- Rôles des utilisateurs (habitant, agent, superviseur, admin).
CREATE TABLE roles (
  id            TINYINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant du rôle',
  code          VARCHAR(20)  NOT NULL COMMENT 'Code technique : habitant, agent, superviseur, admin',
  libelle       VARCHAR(50)  NOT NULL COMMENT 'Libellé affiché',
  acces_web     TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 si le rôle peut se connecter au back-office web',
  acces_mobile  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 si le rôle peut utiliser l''application mobile',
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB COMMENT='Rôles des utilisateurs et canaux d''accès autorisés';

-- Communes couvertes par le service (ex. Yamoussoukro).
CREATE TABLE communes (
  id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant de la commune',
  nom         VARCHAR(80) NOT NULL COMMENT 'Nom de la commune',
  actif       TINYINT(1)  NOT NULL DEFAULT 1 COMMENT '1 si la commune est couverte',
  cree_le     DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
  PRIMARY KEY (id),
  UNIQUE KEY uq_communes_nom (nom)
) ENGINE=InnoDB COMMENT='Communes couvertes par le service de propreté';

-- Quartiers : zone géographique servant au rattachement automatique d'un signalement.
CREATE TABLE quartiers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant du quartier',
  commune_id     SMALLINT UNSIGNED NOT NULL COMMENT 'Commune du quartier',
  nom            VARCHAR(80)  NOT NULL COMMENT 'Nom du quartier',
  centre_lat     DECIMAL(9,6) NOT NULL COMMENT 'Latitude du centre (affichage carte)',
  centre_lng     DECIMAL(9,6) NOT NULL COMMENT 'Longitude du centre (affichage carte)',
  contour_geojson JSON        NULL COMMENT 'Polygone du quartier au format GeoJSON (point-dans-polygone)',
  actif          TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1 si le quartier est actif',
  cree_le        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
  PRIMARY KEY (id),
  UNIQUE KEY uq_quartiers_commune_nom (commune_id, nom),
  CONSTRAINT fk_quartiers_commune FOREIGN KEY (commune_id) REFERENCES communes (id)
) ENGINE=InnoDB COMMENT='Quartiers d''une commune, avec contour pour le rattachement GPS';

-- Types de déchets proposés à l'habitant, avec leur poids dans le score de priorité.
CREATE TABLE types_dechets (
  id            TINYINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant du type',
  code          VARCHAR(30) NOT NULL COMMENT 'Code technique',
  libelle       VARCHAR(60) NOT NULL COMMENT 'Libellé affiché dans l''application',
  poids_priorite TINYINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Points ajoutés au score de priorité',
  couleur_hex   CHAR(7)     NOT NULL DEFAULT '#00965A' COMMENT 'Couleur du marqueur sur la carte',
  actif         TINYINT(1)  NOT NULL DEFAULT 1 COMMENT '1 si proposé à la saisie',
  PRIMARY KEY (id),
  UNIQUE KEY uq_types_code (code)
) ENGINE=InnoDB COMMENT='Types de déchets et poids dans le calcul de priorité';

-- Paramètres de l'application modifiables par l'administrateur.
CREATE TABLE parametres (
  cle          VARCHAR(60)  NOT NULL COMMENT 'Clé du paramètre',
  valeur       VARCHAR(255) NOT NULL COMMENT 'Valeur (texte, nombre ou JSON court)',
  description  VARCHAR(255) NOT NULL COMMENT 'À quoi sert le paramètre',
  modifie_le   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Dernière modification',
  PRIMARY KEY (cle)
) ENGINE=InnoDB COMMENT='Paramètres fonctionnels (délais, rayons, plafonds)';

-- ---------------------------------------------------------------------
-- 2. Utilisateurs, équipes, authentification
-- ---------------------------------------------------------------------

-- Équipes de ramassage, rattachées à une commune.
CREATE TABLE equipes (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant de l''équipe',
  commune_id  SMALLINT UNSIGNED NOT NULL COMMENT 'Commune d''intervention',
  nom         VARCHAR(80) NOT NULL COMMENT 'Nom de l''équipe (ex. Équipe Nord)',
  vehicule    VARCHAR(80) NULL COMMENT 'Véhicule utilisé (ex. Camion benne 12 m³)',
  capacite_signalements SMALLINT UNSIGNED NOT NULL DEFAULT 20 COMMENT 'Nombre maximum d''étapes par tournée',
  actif       TINYINT(1)  NOT NULL DEFAULT 1 COMMENT '1 si l''équipe est active',
  cree_le     DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
  PRIMARY KEY (id),
  UNIQUE KEY uq_equipes_nom (commune_id, nom),
  CONSTRAINT fk_equipes_commune FOREIGN KEY (commune_id) REFERENCES communes (id)
) ENGINE=InnoDB COMMENT='Équipes de ramassage';

-- Quartiers couverts par chaque équipe (une équipe couvre plusieurs quartiers).
CREATE TABLE equipe_quartiers (
  equipe_id   INT UNSIGNED NOT NULL COMMENT 'Équipe',
  quartier_id INT UNSIGNED NOT NULL COMMENT 'Quartier couvert',
  PRIMARY KEY (equipe_id, quartier_id),
  KEY idx_eq_quartier (quartier_id),
  CONSTRAINT fk_eq_equipe   FOREIGN KEY (equipe_id)   REFERENCES equipes (id) ON DELETE CASCADE,
  CONSTRAINT fk_eq_quartier FOREIGN KEY (quartier_id) REFERENCES quartiers (id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Affectation des quartiers aux équipes';

-- Utilisateurs : habitants (téléphone + code SMS), agents, superviseurs et admins (mot de passe).
CREATE TABLE utilisateurs (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant de l''utilisateur',
  role_id        TINYINT UNSIGNED NOT NULL COMMENT 'Rôle',
  nom            VARCHAR(80)  NOT NULL COMMENT 'Nom',
  prenoms        VARCHAR(120) NOT NULL COMMENT 'Prénoms',
  telephone      VARCHAR(20)  NOT NULL COMMENT 'Numéro au format +225XXXXXXXXXX (identifiant de connexion mobile)',
  email          VARCHAR(150) NULL COMMENT 'Email (obligatoire pour superviseur et admin)',
  mot_de_passe   VARCHAR(255) NULL COMMENT 'Hachage Argon2id/bcrypt — NULL pour les habitants (connexion par code SMS)',
  doit_changer_mot_de_passe TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 si le mot de passe doit être changé à la prochaine connexion',
  quartier_id    INT UNSIGNED NULL COMMENT 'Quartier de résidence déclaré (habitant)',
  equipe_id      INT UNSIGNED NULL COMMENT 'Équipe de l''agent',
  commune_id     SMALLINT UNSIGNED NULL COMMENT 'Commune gérée (superviseur)',
  statut         ENUM('actif','suspendu','supprime') NOT NULL DEFAULT 'actif' COMMENT 'État du compte',
  nb_signalements_rejetes SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Compteur de faux signalements (anti-abus)',
  echecs_connexion TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Échecs consécutifs de connexion',
  verrouille_jusqua DATETIME NULL COMMENT 'Compte verrouillé jusqu''à cette date',
  derniere_connexion DATETIME NULL COMMENT 'Date de dernière connexion',
  consentement_le DATETIME NULL COMMENT 'Date d''acceptation des conditions et de la politique de données',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
  modifie_le     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Dernière modification',
  PRIMARY KEY (id),
  UNIQUE KEY uq_utilisateurs_tel (telephone),
  UNIQUE KEY uq_utilisateurs_email (email),
  KEY idx_utilisateurs_role (role_id),
  KEY idx_utilisateurs_equipe (equipe_id),
  CONSTRAINT fk_util_role     FOREIGN KEY (role_id)     REFERENCES roles (id),
  CONSTRAINT fk_util_quartier FOREIGN KEY (quartier_id) REFERENCES quartiers (id) ON DELETE SET NULL,
  CONSTRAINT fk_util_equipe   FOREIGN KEY (equipe_id)   REFERENCES equipes (id) ON DELETE SET NULL,
  CONSTRAINT fk_util_commune  FOREIGN KEY (commune_id)  REFERENCES communes (id) ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Comptes de tous les acteurs';

-- Codes à usage unique envoyés par SMS (inscription et connexion des habitants, réinitialisation).
CREATE TABLE codes_otp (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  telephone    VARCHAR(20) NOT NULL COMMENT 'Numéro destinataire',
  code_hash    VARCHAR(255) NOT NULL COMMENT 'Hachage du code à 6 chiffres (jamais le code en clair)',
  objet        ENUM('connexion','reinitialisation') NOT NULL DEFAULT 'connexion' COMMENT 'Usage du code',
  essais       TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Nombre d''essais (5 maximum)',
  expire_le    DATETIME NOT NULL COMMENT 'Expiration (5 minutes après l''envoi)',
  utilise_le   DATETIME NULL COMMENT 'Date d''utilisation',
  ip           VARCHAR(45) NULL COMMENT 'Adresse IP de la demande',
  cree_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date d''envoi',
  PRIMARY KEY (id),
  KEY idx_otp_tel (telephone, cree_le)
) ENGINE=InnoDB COMMENT='Codes SMS à usage unique';

-- Jetons d'accès de l'API mobile (stockés hachés).
CREATE TABLE jetons_api (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  utilisateur_id INT UNSIGNED NOT NULL COMMENT 'Propriétaire du jeton',
  jeton_hash     CHAR(64) NOT NULL COMMENT 'SHA-256 du jeton (le jeton n''est jamais stocké en clair)',
  appareil       VARCHAR(120) NULL COMMENT 'Description de l''appareil',
  expire_le      DATETIME NOT NULL COMMENT 'Expiration (30 jours glissants)',
  revoque_le     DATETIME NULL COMMENT 'Date de révocation (déconnexion)',
  derniere_utilisation DATETIME NULL COMMENT 'Dernier appel',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
  PRIMARY KEY (id),
  UNIQUE KEY uq_jetons_hash (jeton_hash),
  KEY idx_jetons_util (utilisateur_id),
  CONSTRAINT fk_jetons_util FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Jetons Bearer de l''application mobile';

-- Appareils enregistrés pour les notifications push.
CREATE TABLE appareils_push (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  utilisateur_id INT UNSIGNED NOT NULL COMMENT 'Utilisateur',
  jeton_push     VARCHAR(255) NOT NULL COMMENT 'Jeton Expo / FCM',
  plateforme     ENUM('android','ios') NOT NULL COMMENT 'Système',
  actif          TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 si le jeton est valide',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date d''enregistrement',
  PRIMARY KEY (id),
  UNIQUE KEY uq_push_jeton (jeton_push),
  KEY idx_push_util (utilisateur_id),
  CONSTRAINT fk_push_util FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Jetons de notification push';

-- ---------------------------------------------------------------------
-- 3. Signalements
-- ---------------------------------------------------------------------

-- Signalement d'un tas d'ordures par un habitant.
CREATE TABLE signalements (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  reference       VARCHAR(20)  NOT NULL COMMENT 'Référence lisible SIG-AAAA-NNNNN',
  habitant_id     INT UNSIGNED NOT NULL COMMENT 'Auteur du signalement',
  quartier_id     INT UNSIGNED NULL COMMENT 'Quartier déduit de la position (NULL si hors zone)',
  type_dechet_id  TINYINT UNSIGNED NOT NULL COMMENT 'Type de déchets',
  latitude        DECIMAL(9,6) NOT NULL COMMENT 'Latitude GPS',
  longitude       DECIMAL(9,6) NOT NULL COMMENT 'Longitude GPS',
  precision_m     SMALLINT UNSIGNED NULL COMMENT 'Précision GPS annoncée par le téléphone (mètres)',
  repere          VARCHAR(150) NULL COMMENT 'Repère saisi (ex. derrière le marché)',
  commentaire     VARCHAR(500) NULL COMMENT 'Commentaire libre',
  taille          ENUM('petit','moyen','gros') NOT NULL DEFAULT 'moyen' COMMENT 'Taille estimée du tas',
  statut          ENUM('en_attente','valide','assigne','ramasse','rejete','doublon','impossible') NOT NULL DEFAULT 'en_attente' COMMENT 'Statut (voir architecture.md §6)',
  score_priorite  SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Score recalculé chaque nuit et à chaque confirmation',
  nb_confirmations SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Nombre d''habitants qui confirment « toujours là »',
  doublon_de_id   INT UNSIGNED NULL COMMENT 'Signalement principal si celui-ci est un doublon',
  motif_rejet     VARCHAR(255) NULL COMMENT 'Motif de rejet ou d''impossibilité',
  valide_par      INT UNSIGNED NULL COMMENT 'Superviseur qui a validé ou rejeté',
  valide_le       DATETIME NULL COMMENT 'Date de validation',
  ramasse_par     INT UNSIGNED NULL COMMENT 'Agent qui a confirmé le ramassage',
  ramasse_le      DATETIME NULL COMMENT 'Date du ramassage',
  cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date du signalement',
  modifie_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Dernière modification',
  PRIMARY KEY (id),
  UNIQUE KEY uq_signalements_ref (reference),
  KEY idx_sig_statut_quartier (statut, quartier_id),
  KEY idx_sig_habitant (habitant_id, cree_le),
  KEY idx_sig_geo (latitude, longitude),
  KEY idx_sig_priorite (statut, score_priorite),
  CONSTRAINT fk_sig_habitant FOREIGN KEY (habitant_id)    REFERENCES utilisateurs (id),
  CONSTRAINT fk_sig_quartier FOREIGN KEY (quartier_id)    REFERENCES quartiers (id) ON DELETE SET NULL,
  CONSTRAINT fk_sig_type     FOREIGN KEY (type_dechet_id) REFERENCES types_dechets (id),
  CONSTRAINT fk_sig_doublon  FOREIGN KEY (doublon_de_id)  REFERENCES signalements (id) ON DELETE SET NULL,
  CONSTRAINT fk_sig_valide   FOREIGN KEY (valide_par)     REFERENCES utilisateurs (id) ON DELETE SET NULL,
  CONSTRAINT fk_sig_ramasse  FOREIGN KEY (ramasse_par)    REFERENCES utilisateurs (id) ON DELETE SET NULL,
  CONSTRAINT ck_sig_lat CHECK (latitude BETWEEN -90 AND 90),
  CONSTRAINT ck_sig_lng CHECK (longitude BETWEEN -180 AND 180)
) ENGINE=InnoDB COMMENT='Signalements de tas d''ordures';

-- Photos d'un signalement : photo avant (habitant) et photo après (agent).
CREATE TABLE signalement_photos (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  signalement_id INT UNSIGNED NOT NULL COMMENT 'Signalement',
  type_photo     ENUM('avant','apres') NOT NULL COMMENT 'Avant = constat, après = preuve de ramassage',
  chemin         VARCHAR(255) NOT NULL COMMENT 'Chemin du fichier hors du dossier public (nom aléatoire)',
  mime           VARCHAR(30)  NOT NULL COMMENT 'Type MIME vérifié (image/jpeg, image/png, image/webp)',
  taille_octets  INT UNSIGNED NOT NULL COMMENT 'Taille après compression',
  ajoute_par     INT UNSIGNED NOT NULL COMMENT 'Auteur de la photo',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date d''ajout',
  PRIMARY KEY (id),
  KEY idx_photos_sig (signalement_id),
  CONSTRAINT fk_photos_sig  FOREIGN KEY (signalement_id) REFERENCES signalements (id) ON DELETE CASCADE,
  CONSTRAINT fk_photos_util FOREIGN KEY (ajoute_par)     REFERENCES utilisateurs (id)
) ENGINE=InnoDB COMMENT='Photos avant / après';

-- Confirmations « toujours là » par d'autres habitants (fait monter la priorité).
CREATE TABLE signalement_confirmations (
  signalement_id INT UNSIGNED NOT NULL COMMENT 'Signalement confirmé',
  habitant_id    INT UNSIGNED NOT NULL COMMENT 'Habitant qui confirme',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de confirmation',
  PRIMARY KEY (signalement_id, habitant_id),
  KEY idx_conf_habitant (habitant_id),
  CONSTRAINT fk_conf_sig  FOREIGN KEY (signalement_id) REFERENCES signalements (id) ON DELETE CASCADE,
  CONSTRAINT fk_conf_util FOREIGN KEY (habitant_id)    REFERENCES utilisateurs (id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Un habitant confirme une seule fois un signalement';

-- Historique de chaque changement de statut (affiché à l'habitant comme suivi).
CREATE TABLE historique_statuts (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  signalement_id INT UNSIGNED NOT NULL COMMENT 'Signalement',
  ancien_statut  VARCHAR(20) NULL COMMENT 'Statut avant (NULL à la création)',
  nouveau_statut VARCHAR(20) NOT NULL COMMENT 'Statut après',
  auteur_id      INT UNSIGNED NULL COMMENT 'Auteur du changement (NULL = système)',
  commentaire    VARCHAR(255) NULL COMMENT 'Motif ou précision',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date du changement',
  PRIMARY KEY (id),
  KEY idx_hist_sig (signalement_id, cree_le),
  CONSTRAINT fk_hist_sig  FOREIGN KEY (signalement_id) REFERENCES signalements (id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_util FOREIGN KEY (auteur_id)      REFERENCES utilisateurs (id) ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Suivi des statuts d''un signalement';

-- ---------------------------------------------------------------------
-- 4. Tournées de ramassage
-- ---------------------------------------------------------------------

-- Tournée : liste ordonnée de signalements à ramasser par une équipe un jour donné.
CREATE TABLE tournees (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  reference     VARCHAR(20) NOT NULL COMMENT 'Référence TRN-AAAA-NNNN',
  equipe_id     INT UNSIGNED NOT NULL COMMENT 'Équipe qui réalise la tournée',
  date_prevue   DATE NOT NULL COMMENT 'Jour de la tournée',
  depart_lat    DECIMAL(9,6) NOT NULL COMMENT 'Point de départ (dépôt) — latitude',
  depart_lng    DECIMAL(9,6) NOT NULL COMMENT 'Point de départ (dépôt) — longitude',
  statut        ENUM('brouillon','planifiee','en_cours','terminee','annulee') NOT NULL DEFAULT 'brouillon' COMMENT 'Statut de la tournée',
  distance_km   DECIMAL(6,2) NULL COMMENT 'Distance estimée de l''itinéraire optimisé',
  cree_par      INT UNSIGNED NOT NULL COMMENT 'Superviseur qui a créé la tournée',
  demarree_le   DATETIME NULL COMMENT 'Début réel',
  terminee_le   DATETIME NULL COMMENT 'Fin réelle',
  cree_le       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
  PRIMARY KEY (id),
  UNIQUE KEY uq_tournees_ref (reference),
  KEY idx_tournees_equipe_date (equipe_id, date_prevue),
  CONSTRAINT fk_trn_equipe FOREIGN KEY (equipe_id) REFERENCES equipes (id),
  CONSTRAINT fk_trn_cree   FOREIGN KEY (cree_par)  REFERENCES utilisateurs (id)
) ENGINE=InnoDB COMMENT='Tournées de ramassage';

-- Étapes d'une tournée (un signalement = une étape, dans l'ordre optimisé).
CREATE TABLE tournee_etapes (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  tournee_id     INT UNSIGNED NOT NULL COMMENT 'Tournée',
  signalement_id INT UNSIGNED NOT NULL COMMENT 'Signalement à ramasser',
  ordre          SMALLINT UNSIGNED NOT NULL COMMENT 'Position dans l''itinéraire (1 = premier)',
  statut         ENUM('a_faire','fait','impossible') NOT NULL DEFAULT 'a_faire' COMMENT 'État de l''étape',
  motif          VARCHAR(255) NULL COMMENT 'Motif si impossible (accès bloqué, tas trop gros…)',
  fait_le        DATETIME NULL COMMENT 'Date de traitement',
  PRIMARY KEY (id),
  UNIQUE KEY uq_etape_ordre (tournee_id, ordre),
  UNIQUE KEY uq_etape_sig (tournee_id, signalement_id),
  KEY idx_etape_sig (signalement_id),
  CONSTRAINT fk_etape_trn FOREIGN KEY (tournee_id)     REFERENCES tournees (id) ON DELETE CASCADE,
  CONSTRAINT fk_etape_sig FOREIGN KEY (signalement_id) REFERENCES signalements (id)
) ENGINE=InnoDB COMMENT='Étapes ordonnées d''une tournée';

-- ---------------------------------------------------------------------
-- 5. Notifications et journal
-- ---------------------------------------------------------------------

-- Notifications envoyées aux utilisateurs (push et/ou SMS), visibles dans l'application.
CREATE TABLE notifications (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  utilisateur_id INT UNSIGNED NOT NULL COMMENT 'Destinataire',
  signalement_id INT UNSIGNED NULL COMMENT 'Signalement concerné',
  canal          ENUM('push','sms','interne') NOT NULL DEFAULT 'push' COMMENT 'Canal d''envoi',
  titre          VARCHAR(100) NOT NULL COMMENT 'Titre',
  message        VARCHAR(255) NOT NULL COMMENT 'Texte',
  envoye         TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 si l''envoi a réussi',
  lu_le          DATETIME NULL COMMENT 'Date de lecture',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de création',
  PRIMARY KEY (id),
  KEY idx_notif_util (utilisateur_id, lu_le),
  CONSTRAINT fk_notif_util FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_sig  FOREIGN KEY (signalement_id) REFERENCES signalements (id) ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Notifications aux utilisateurs';

-- Journal d'audit non modifiable : toute action sensible, avec ancienne et nouvelle valeur.
CREATE TABLE journal_audit (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Identifiant',
  utilisateur_id INT UNSIGNED NULL COMMENT 'Auteur (NULL = système / cron)',
  action         VARCHAR(60)  NOT NULL COMMENT 'Code de l''action (ex. signalement.valider)',
  entite         VARCHAR(40)  NOT NULL COMMENT 'Table concernée',
  entite_id      VARCHAR(40)  NULL COMMENT 'Identifiant de la ligne concernée',
  ancienne_valeur JSON NULL COMMENT 'Valeurs avant',
  nouvelle_valeur JSON NULL COMMENT 'Valeurs après',
  ip             VARCHAR(45)  NULL COMMENT 'Adresse IP',
  user_agent     VARCHAR(255) NULL COMMENT 'Navigateur ou appareil',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Date de l''action',
  PRIMARY KEY (id),
  KEY idx_audit_entite (entite, entite_id),
  KEY idx_audit_util (utilisateur_id, cree_le)
) ENGINE=InnoDB COMMENT='Journal d''audit (insertion seule)';

-- Le journal d'audit ne peut être ni modifié ni supprimé.
DELIMITER //
CREATE TRIGGER trg_audit_no_update BEFORE UPDATE ON journal_audit FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'journal_audit est en insertion seule';
END//
CREATE TRIGGER trg_audit_no_delete BEFORE DELETE ON journal_audit FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'journal_audit est en insertion seule';
END//
DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- 6. Données de référence
-- =====================================================================

INSERT INTO roles (code, libelle, acces_web, acces_mobile) VALUES
 ('habitant',    'Habitant',               0, 1),
 ('agent',       'Agent de ramassage',     0, 1),
 ('superviseur', 'Superviseur propreté',   1, 0),
 ('admin',       'Administrateur',         1, 0);

INSERT INTO types_dechets (code, libelle, poids_priorite, couleur_hex) VALUES
 ('ordures',     'Ordures ménagères',        10, '#00965A'),
 ('encombrants', 'Encombrants',              15, '#2563EB'),
 ('gravats',     'Gravats',                   5, '#8A7F72'),
 ('vegetaux',    'Déchets verts',             5, '#4CAF50'),
 ('dangereux',   'Déchets dangereux / brûlés',30, '#E11D48'),
 ('caniveau',    'Caniveau bouché',          20, '#F08714');

INSERT INTO parametres (cle, valeur, description) VALUES
 ('depot_libelle', 'Garage municipal', 'Nom du point de départ et de retour des tournées'),
 ('depot_lat', '6.8190', 'Latitude du dépôt des véhicules'),
 ('depot_lng', '-5.2740', 'Longitude du dépôt des véhicules'),
 ('rayon_doublon_m',            '30',  'Distance en mètres sous laquelle un nouveau signalement est proposé comme doublon'),
 ('fenetre_doublon_jours',      '7',   'Seuls les signalements ouverts de moins de N jours sont comparés pour les doublons'),
 ('max_signalements_jour',      '5',   'Nombre maximum de signalements par habitant et par jour'),
 ('seuil_suspension_rejets',    '5',   'Nombre de signalements rejetés avant suspension automatique du compte'),
 ('priorite_points_par_jour',   '5',   'Points de priorité ajoutés par jour d''ancienneté'),
 ('priorite_plafond_jours',     '14',  'Ancienneté maximale prise en compte (jours)'),
 ('priorite_points_confirmation','10', 'Points ajoutés par confirmation « toujours là »'),
 ('priorite_plafond_confirmations','5','Nombre maximum de confirmations prises en compte'),
 ('priorite_bonus_taille',      '{"petit":0,"moyen":5,"gros":15}', 'Points ajoutés selon la taille du tas'),
 ('photo_taille_max_ko',        '5120','Taille maximale d''une photo envoyée (Ko) avant compression'),
 ('otp_duree_minutes',          '5',   'Durée de validité d''un code SMS'),
 ('otp_max_par_heure',          '3',   'Nombre maximum de codes SMS par numéro et par heure'),
 ('retention_photos_mois',      '12',  'Durée de conservation des photos après ramassage (mois)');

-- Données de démonstration (commune et quartiers de Yamoussoukro — coordonnées approximatives)
INSERT INTO communes (nom) VALUES ('Yamoussoukro');

INSERT INTO quartiers (commune_id, nom, centre_lat, centre_lng) VALUES
 (1, 'Habitat',        6.8210, -5.2760),
 (1, 'Dioulakro',      6.8290, -5.2690),
 (1, 'N''Zuessy',      6.8150, -5.2880),
 (1, 'Morofè',         6.8350, -5.2610),
 (1, 'Kokrenou',       6.8060, -5.2700),
 (1, 'Assabou',        6.8330, -5.2840),
 (1, 'Millionnaire',   6.8020, -5.2810),
 (1, '220 Logements',  6.8240, -5.2570);

INSERT INTO equipes (commune_id, nom, vehicule, capacite_signalements) VALUES
 (1, 'Équipe Nord', 'Camion benne 12 m³', 20),
 (1, 'Équipe Sud',  'Tricycle + remorque', 12);

INSERT INTO equipe_quartiers (equipe_id, quartier_id) VALUES
 (1, 2), (1, 4), (1, 6), (1, 8),
 (2, 1), (2, 3), (2, 5), (2, 7);

-- Comptes de démonstration : les mots de passe sont à définir au premier déploiement (voir securite.md §1).
INSERT INTO utilisateurs (role_id, nom, prenoms, telephone, email, quartier_id, equipe_id, commune_id, consentement_le) VALUES
 (4, 'Admin',    'Système',       '+2250700000001', 'admin@zerotas.ci',       NULL, NULL, 1, NOW()),
 (3, 'Koné',     'Awa',           '+2250700000002', 'superviseur@zerotas.ci', NULL, NULL, 1, NOW()),
 (2, 'Traoré',   'Ibrahim',       '+2250700000003', NULL,                     NULL, 1,    NULL, NOW()),
 (2, 'Yao',      'Serge',         '+2250700000004', NULL,                     NULL, 2,    NULL, NOW()),
 (1, 'Kouassi',  'Ange Désiré',   '+2250700000005', NULL,                     2,    NULL, NULL, NOW()),
 (1, 'Bamba',    'Mariam',        '+2250700000006', NULL,                     4,    NULL, NULL, NOW());

-- Fin du script
