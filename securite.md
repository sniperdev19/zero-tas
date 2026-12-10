# Sécurité — Zéro Tas

## 1. Authentification

| Acteur | Méthode | Détails |
|---|---|---|
| Habitant (mobile) | Téléphone + **code SMS à 6 chiffres** | Code généré par `random_int`, stocké **haché** (`password_hash`), valable 5 min, 5 essais maximum, 3 codes par numéro et par heure, 10 par IP et par heure. |
| Agent (mobile) | Téléphone + mot de passe | Mot de passe défini par le superviseur à la création, changement obligatoire à la première connexion. |
| Superviseur, admin (web) | Email + mot de passe **+ code SMS** (double facteur) | Le code SMS est demandé à chaque nouvelle session. |

- Mots de passe : **Argon2id** (`password_hash(PASSWORD_ARGON2ID)`, à défaut bcrypt coût 12), 10 caractères minimum, refus des mots de passe trop courants.
- Verrouillage : après **5 échecs**, compte verrouillé 15 minutes (`utilisateurs.verrouille_jusqua`), message identique quelle que soit la cause (« identifiants incorrects »).
- **Jetons API** : 32 octets aléatoires, envoyés une seule fois au téléphone, stockés en base sous forme **SHA-256**, valables 30 jours glissants, révoqués à la déconnexion ou à la suspension du compte. Côté mobile : `expo-secure-store` uniquement.
- **Sessions web** : cookie `HttpOnly`, `Secure`, `SameSite=Lax`, identifiant régénéré à la connexion, expiration après 30 min d'inactivité.
- Comptes de démonstration du `.sql` : **aucun mot de passe** ; ils sont définis au premier déploiement par `bin/cron.php init-admin` (mot de passe saisi en console, jamais dans un fichier).

## 2. Rôles et portée des données

| Rôle | Voit | Peut modifier |
|---|---|---|
| Habitant | Ses signalements ; les signalements **ouverts** proches (photo, type, statut — **jamais** le nom ni le téléphone de l'auteur) | Son profil ; ses confirmations |
| Agent | La tournée **de son équipe** du jour, avec les étapes | Le statut des étapes de cette tournée |
| Superviseur | Tous les signalements, tournées et équipes **de sa commune** | Statuts, tournées, équipes de sa commune |
| Admin | Tout | Utilisateurs, quartiers, types, paramètres ; lecture du journal |

- La portée est vérifiée **dans le service**, pas seulement dans l'interface : toute requête sur un objet hors portée renvoie **404** (ne pas révéler qu'il existe).
- Les identifiants dans les URL ne suffisent jamais : chaque requête de modèle filtre sur l'utilisateur, l'équipe ou la commune.

## 3. Protection des entrées et des sorties

- **SQL** : uniquement des requêtes préparées PDO (`PDO::ATTR_EMULATE_PREPARES = false`) ; noms de colonnes de tri choisis dans une liste blanche.
- **Affichage** : échappement systématique `htmlspecialchars(…, ENT_QUOTES, 'UTF-8')` dans les vues ; aucune donnée utilisateur dans du JavaScript inline ; **CSP** stricte (`default-src 'self'`, tuiles OSM autorisées en `img-src`).
- **CSRF** : jeton par session sur tout formulaire et toute requête POST du back-office.
- **Validation** : chaque champ a un type, une longueur et une plage (latitude, longitude, énumérations) ; refus avec 422.
- **Fichiers envoyés (photos)** :
  - vrai type vérifié avec `finfo` (JPEG, PNG, WebP uniquement), taille maximale 5 Mo ;
  - **ré-encodage** en JPEG (suppression des métadonnées EXIF, dont la position GPS du téléphone et le modèle d'appareil) ;
  - nom aléatoire (`bin2hex(random_bytes(16))`), stockage dans `storage/photos/AAAA/MM/` **hors du dossier public** ;
  - lecture par un contrôleur qui vérifie les droits ; Nginx n'exécute aucun script dans `storage/`.
- **Limite de débit** : API 60 requêtes / min / jeton ; routes d'authentification 10 / min / IP ; 5 signalements / jour / habitant (paramètre).
- **Anti-abus** : après 5 signalements rejetés (`seuil_suspension_rejets`), compte suspendu automatiquement et signalé à l'admin.

## 4. Journal d'audit

- Table `journal_audit` en **insertion seule** : les triggers `trg_audit_no_update` et `trg_audit_no_delete` bloquent toute modification ou suppression.
- Actions journalisées (avec **ancienne et nouvelle valeur** en JSON) : connexions réussies et échouées, changements de statut, création / modification / suspension d'utilisateur, modification de quartier, d'équipe, de type de déchets ou de paramètre, création / annulation de tournée, exports CSV.
- Le compte de base de données de l'application n'a pas le droit `DROP` ni `TRIGGER` en production.

## 5. Données personnelles (ARTCI — Côte d'Ivoire)

Cadre : **loi n° 2013-450 du 19 juin 2013** relative à la protection des données à caractère personnel ; autorité de contrôle : **ARTCI**.

- **Déclaration / demande d'autorisation auprès de l'ARTCI** avant la mise en production (traitement de numéros de téléphone, de photos et de positions GPS). Responsable du traitement : le client (mairie) ; à défaut, Sniper pour la version de démonstration.
- **Minimisation** : on collecte le nom, les prénoms, le téléphone et le quartier de l'habitant ; la position et la photo **du tas**, pas de l'habitant. Les photos sont ré-encodées sans EXIF.
- **Consentement** : case à cocher à l'inscription, date stockée dans `utilisateurs.consentement_le` ; politique de confidentialité accessible depuis le profil.
- **Information** : l'habitant est averti de ne pas photographier de personnes ; le superviseur rejette toute photo où une personne est identifiable.
- **Droits** : accès, rectification et suppression depuis le profil (« Supprimer mon compte ») ; la suppression anonymise les signalements (auteur remplacé par un compte « Anonyme ») au lieu de les effacer.
- **Conservation** : photos supprimées `retention_photos_mois` (12) mois après ramassage ; codes SMS et jetons expirés purgés chaque nuit ; journal d'audit conservé 3 ans.
- Données hébergées sur des VPS dont la localisation est indiquée dans la déclaration ARTCI.

## 6. Disponibilité et sauvegardes

- **Sauvegarde quotidienne** à 03:00 : `mysqldump --single-transaction` + archive de `storage/photos`, chiffrées (GPG), copiées **hors du serveur** (stockage objet ou second VPS).
- **Rétention** : 7 sauvegardes journalières, 4 hebdomadaires, 6 mensuelles.
- **Test de restauration** : une fois par mois sur le VPS de test, résultat noté dans `memoire.md`.
- **Mises à jour** : mises à jour de sécurité Ubuntu automatiques (`unattended-upgrades`), revue mensuelle complète du VPS (PHP, Nginx, MariaDB, dépendances Composer et npm).
- **Pare-feu** (`ufw`) : seuls **22** (SSH **par clé uniquement**, mot de passe et root désactivés), **80** (redirection) et **443** ouverts ; MariaDB écoute sur `127.0.0.1`.
- **fail2ban** sur SSH et sur les routes de connexion (lecture des logs Nginx).
- **HTTPS** obligatoire (Let's Encrypt, renouvellement automatique), HSTS.
- Surveillance : sonde de disponibilité toutes les 5 min, alerte email/SMS à Sniper.

## 7. Secrets

- Tous les secrets dans `.env` (clé SMS, clé Expo, identifiants base, clé de chiffrement des sauvegardes), **jamais commités** ; `.env.example` sans valeurs.
- Droits : `.env` en 600, propriétaire l'utilisateur PHP-FPM.
- `APP_DEBUG=false` en production.

## 8. Checklist avant chaque livraison

- [ ] Toutes les requêtes SQL nouvelles sont préparées.
- [ ] Toutes les sorties nouvelles sont échappées.
- [ ] Chaque nouveau POST web vérifie le CSRF.
- [ ] Chaque nouvelle route a un contrôle de rôle **et** de portée (test : un autre utilisateur reçoit 404).
- [ ] Les photos passent par `PhotoService` (type, taille, ré-encodage, hors public).
- [ ] Les actions sensibles nouvelles écrivent dans `journal_audit`.
- [ ] Aucun secret, mot de passe ou jeton dans le code, les logs ou les réponses d'erreur.
- [ ] `APP_DEBUG=false` sur le VPS concerné ; aucune trace d'erreur affichée.
- [ ] Les limites de débit s'appliquent aux nouvelles routes.
- [ ] Les dépendances ajoutées sont à jour et sans vulnérabilité connue (`composer audit`, `npm audit`).
- [ ] Les tests passent, dont ceux des données de contrôle (`memoire.md` §6).
- [ ] `memoire.md` est à jour.

## 9. Procédure en cas d'incident

1. **Contenir** : couper l'accès concerné (révoquer les jetons, suspendre le compte, mettre le site en maintenance si besoin).
2. **Préserver les traces** : copier les logs Nginx, PHP, `storage/logs` et l'extrait de `journal_audit` avant toute correction.
3. **Évaluer** : quelles données, combien d'utilisateurs, depuis quand.
4. **Corriger** la faille, changer les secrets exposés (`.env`, mots de passe de service), restaurer si des données ont été altérées.
5. **Informer** : le client sans délai ; l'**ARTCI** et les personnes concernées si des données personnelles ont fuité, dans les délais prévus par la réglementation.
6. **Retour d'expérience** : noter l'incident, la cause et les mesures dans `memoire.md` ; ajouter un point à la checklist §8 si nécessaire.
