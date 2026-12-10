-- Phase 4 : depot de depart des tournees, changement de mot de passe obligatoire (securite.md §1).
-- Rejouable sans erreur ; a appliquer sur une base existante.

INSERT IGNORE INTO parametres (cle, valeur, description) VALUES
 ('depot_libelle', 'Garage municipal', 'Nom du point de départ et de retour des tournées'),
 ('depot_lat',     '6.8190',           'Latitude du dépôt des véhicules'),
 ('depot_lng',     '-5.2740',          'Longitude du dépôt des véhicules');

SET @manque := (SELECT COUNT(*) = 0 FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'utilisateurs'
                  AND column_name = 'doit_changer_mot_de_passe');
SET @sql := IF(@manque,
  'ALTER TABLE utilisateurs ADD COLUMN doit_changer_mot_de_passe TINYINT(1) NOT NULL DEFAULT 0
     COMMENT ''1 si le mot de passe doit être changé à la prochaine connexion'' AFTER mot_de_passe',
  'SELECT 1');
PREPARE migration FROM @sql;
EXECUTE migration;
DEALLOCATE PREPARE migration;
