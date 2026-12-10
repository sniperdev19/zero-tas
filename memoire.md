# Mémoire du projet — Zéro Tas

> **Fichier à lire en premier**, au début de chaque session de travail.
> Il contient ce qui est décidé, ce qui reste ouvert et ce qui a été fait.
> **Le mettre à jour à la fin de chaque tâche** (voir `cycle.md`, partie B, étape 8).
>
> Dernière mise à jour : **10/12/2026** — phase 1 (socle backend) codée et testée en local.

---

## 1. Le projet en bref

**Zéro Tas** (nom provisoire) est une application de **signalement des tas d'ordures**. Elle met en relation les habitants, qui signalent un tas avec une photo et leur position, et les équipes de ramassage, qui voient les signalements sur une carte, suivent une tournée optimisée et confirment le ramassage.

- **Ce qu'elle remplace** : les signalements informels (appels, bouche-à-oreille, réseaux sociaux) et les tournées « au feeling », sans vue d'ensemble par quartier.
- **Ce qu'elle couvre** : le signalement, la validation, la planification des tournées, le ramassage avec preuve photo, le suivi pour l'habitant et un tableau de bord par quartier.
- **Client cible** : un service de propreté municipal (hypothèse de travail : Mairie de Yamoussoukro). Voir point ouvert n°1.
- **Réalisation** : Sniper — Botchi Claude Emmanuel, chef de projet et développeur. Projet **#1 de la série TikTok « 50 projets »** (@sniper.dev), thème n°38 « Gestion des déchets ».
- **Documents de référence** : épisodes 1 (présentation), 2 (conception : base de données et maquettes) et 3 (le serveur) de la série ; ce dossier. *Il n'existe pas encore de cahier des charges formel* (point ouvert n°2).

## 2. Périmètre v1

| Dans le périmètre (v1) | Hors périmètre (v2 ou plus tard) |
|---|---|
| Inscription / connexion de l'habitant par numéro de téléphone et code SMS | Connexion Google / Facebook |
| Signalement : photo, position GPS automatique, type, taille, repère, commentaire | Détection automatique des déchets sur la photo (IA de vision) |
| Détection des doublons proches (rayon paramétrable) et confirmation « toujours là » | Signalement anonyme sans compte |
| Suivi du signalement par l'habitant (statuts + notifications push) | Points de fidélité / récompenses pour les habitants |
| Back-office web : validation, rejet, carte, tournées, quartiers, équipes, utilisateurs, statistiques, paramètres, journal | Paiement de redevance d'enlèvement |
| Calcul automatique de la priorité de chaque signalement | Suivi GPS en temps réel des camions |
| Tournée optimisée (plus proche voisin + 2-opt) pour chaque équipe | Optimisation multi-camions avec capacités en volume |
| Application agent : tournée du jour, carte, itinéraire, ramassé avec photo après, impossible avec motif | Mode hors-ligne complet (v1 : file d'envoi locale seulement pour la photo « après ») |
| Export CSV des signalements et statistiques | API ouverte pour des tiers |

## 3. Acteurs

| Rôle (`roles.code`) | Qui | En une phrase |
|---|---|---|
| `habitant` | Tout résident avec un smartphone Android ou iOS | Signale un tas, suit son traitement, confirme les tas signalés par d'autres. |
| `agent` | Agent de ramassage d'une équipe | Suit sa tournée du jour sur mobile et confirme chaque ramassage avec une photo. |
| `superviseur` | Responsable propreté de la commune | Valide ou rejette les signalements, crée les tournées, suit les quartiers. |
| `admin` | Administrateur technique (mairie ou Sniper) | Gère les comptes, quartiers, équipes, types de déchets, paramètres et consulte le journal d'audit. |

**Acteurs secondaires** : fournisseur SMS (codes de connexion), service de notifications push (Expo Push / FCM), tâche planifiée (cron : recalcul des priorités, purge, rappels), service de cartes (tuiles OpenStreetMap).

## 4. Décisions prises

| Date | Décision |
|---|---|
| 07/12/2026 | Backend en **PHP 8.2 natif, architecture MVC** (pas de framework), MySQL 8 / MariaDB 10.6+, PDO. |
| 07/12/2026 | Application mobile **React Native (Expo)**, une seule app pour l'habitant et l'agent ; l'interface dépend du rôle. |
| 07/12/2026 | L'API renvoie du **JSON** (la « Vue » du MVC côté API) ; le back-office web est rendu côté serveur (vues PHP). |
| 07/12/2026 | Tables de base issues de l'épisode 2 : utilisateurs, quartiers, signalements, complétées ici (19 tables). |
| 10/12/2026 | Connexion habitant **sans mot de passe** : téléphone + code SMS à 6 chiffres. Agents, superviseurs, admins : mot de passe (et code SMS pour le web, voir `securite.md`). |
| 10/12/2026 | Le quartier d'un signalement est **déduit de la position** (point dans le polygone du quartier), jamais choisi par l'habitant. |
| 10/12/2026 | « L'IA » de la v1 = **priorisation par score + optimisation d'itinéraire** (algorithme, pas de modèle entraîné). |
| 10/12/2026 | Cartes : **OpenStreetMap** (Leaflet côté web, react-native-maps côté mobile) ; itinéraire routier réel en option via OSRM (point ouvert n°5). |
| 10/12/2026 | Nom provisoire **Zéro Tas**, palette verte (#00965A) et orange (#F08714). |
| 10/12/2026 | Base de données : **MySQL 8** (8.0.31 en local, port 3306). |
| 10/12/2026 | Les écarts entre maquettes et documents sont **corrigés au fur et à mesure**, au moment de coder l'écran concerné. |
| 10/12/2026 | Connexion web : case « Se souvenir de cet appareil » **retirée** (code SMS à chaque session, `securite.md` §1). « Mot de passe oublié » pas encore proposé. |
| 10/12/2026 | Carte mobile : **Leaflet dans une WebView** (`react-native-webview`) à la place de `react-native-maps`, dont les tuiles étaient refusées (403) par OpenStreetMap. Leaflet est embarqué dans l'application (`npm run leaflet`). |

## 5. Points ouverts à valider

1. **Client réel** : l'application est-elle proposée à une mairie précise (Yamoussoukro ?) ou reste-t-elle un projet de démonstration pour la série ? Cela change l'hébergement, le fournisseur SMS et la déclaration ARTCI.
2. **Cahier des charges** : aucun CDC formel n'existe ; ce dossier s'appuie sur les épisodes 1 à 3. À formaliser (skill cahier-des-charges) si un client se présente.
3. **Nom définitif** de l'application et logo (le logo des maquettes est provisoire).
4. **Fournisseur SMS** (Orange CI, MTN, agrégateur) et coût par SMS : la connexion de l'habitant en dépend. Alternative moins chère à étudier : code par WhatsApp.
5. **Distances** : la v1 estime les distances à vol d'oiseau × 1,3. Faut-il brancher OSRM (serveur à héberger) pour des distances routières réelles ?
6. **Contours des quartiers** : il faut les polygones GeoJSON réels des quartiers ; les données de démonstration n'ont que des centres approximatifs. Hypothèse en attendant : rattachement au quartier dont le centre est le plus proche (moins de 1,5 km).
7. **Écran ajouté par rapport aux épisodes** : « Déjà signalé ? » (`maquettes/mobile/habitant/07-deja-signale`), où un habitant confirme qu'un tas existant est « toujours là » au lieu de créer un doublon. À valider.
8. **Rétention des photos** : 12 mois après ramassage proposés (paramètre `retention_photos_mois`).
9. **Ramassage impossible** : retour automatique à `valide` (maquette web/08) ou statut `impossible` à revalider (`architecture.md` §6) ?
10. **Droits du superviseur** : les maquettes lui montrent Utilisateurs, Paramètres et Journal, réservés à l'admin par les routes.
11. **Absents du schéma** : remarque et photo sur une étape (agent/05 et 06), chef d'équipe (web/10), changement de mot de passe obligatoire à la première connexion (`securite.md` §1).
12. **Distance parcourue** (agent/07) : suppose un suivi GPS, hors périmètre v1.
13. **Scores des maquettes** non conformes à la formule (SIG-00044, 00056, 00057) : la formule de `architecture.md` fait foi.

Hypothèses prises en phase 2, à confirmer :

14. **Inscription** : nom et prénoms restent vides à la première connexion ; l'habitant les ajoute depuis son profil.
15. **Photos des autres** : visibles seulement une fois le tas modéré (`valide` ou `assigne`).
16. **Confirmation** : on ne confirme pas son propre signalement ; la notification ne nomme pas le voisin (la maquette habitant/11 affiche un nom).
17. **Connexion SMS** : réservée aux habitants ; les agents passent par « Je suis un agent de ramassage » (phase 4).
18. **Photo de la galerie** (maquette habitant/05) : la position enregistrée est celle du téléphone à l'envoi, pas celle de la prise de vue. À garder ?
19. **Supprimer mon compte** (maquette habitant/12) : pas encore fait ; demande un compte « Anonyme » dans la base (migration).
20. **Tuiles de carte en production** : `tile.openstreetmap.org` convient aux essais et à un faible trafic ; fournisseur de tuiles à choisir.
21. **Texte de confidentialité et conditions** : version provisoire dans l'application, à rédiger et faire valider.
22. **npm audit (mobile)** : 3 alertes modérées dans l'outillage d'Expo (`@expo/fingerprint` → `minimatch`) ; le seul correctif proposé redescend à Expo 52. À revoir à la prochaine mise à jour d'Expo.

Hypothèses prises en phase 3, à confirmer :

23. **Taux de ramassage** : ramassés ÷ validés (glossaire §7), sur les signalements créés dans le mois. Les maquettes divisaient par les signalés.
24. **Décisions** : valider, rejeter et marquer en doublon seulement depuis `en_attente`, par un superviseur. L'admin consulte sans décider (`securite.md` §2 : il voit tout).
25. **Hors zone** : un tas sans quartier est visible et traitable par tous les superviseurs.
26. **Doublon** : ne compte pas comme un rejet pour la suspension automatique. Les confirmations ne sont pas reportées sur le signalement d'origine.
27. **Couleurs des repères** : remplissage = type de déchets (`phase.md`), contour = statut (maquette web/05).
28. **Seuils d'affichage** : priorité haute à partir de 70, moyenne à partir de 40 ; taux par quartier rouge sous 60 %, orange jusqu'à 75 %.
29. **Contours importés** : les signalements déjà enregistrés gardent leur quartier.
30. **Score de priorité** : les points d'ancienneté ne s'ajoutent qu'à la validation ou à une confirmation tant que le recalcul de nuit (phase 5) n'existe pas.
31. **Graphique du tableau de bord** : dessiné en SVG par le serveur, sans Chart.js (prévu pour les statistiques ?).
32. **Reporté à plus tard** : export CSV, cloche de notifications web, « Nouvelle tournée » et tournées sur la carte (phases 4 et 5).

Hypothèses prises en phase 4, à confirmer :

33. **Ramassage impossible** (répond au point 9) : le signalement passe en `impossible` (`architecture.md` §6) ; le superviseur le remet en « Validé » depuis sa fiche. La note de la maquette web/08 (retour automatique) n'est pas suivie.
34. **Fin de tournée avec des étapes restantes** (maquette agent/03) : les signalements non traités redeviennent « Validé ».
35. **Une seule tournée planifiée ou en cours par équipe et par jour.** Les brouillons sont libres ; un signalement devient « Assigné » à la planification seulement. L'agent ne démarre que le jour prévu.
36. **Tas hors zone** : jamais proposés dans une tournée, faute d'équipe.
37. **Dépôt** : un seul, dans la table `parametres` (`depot_*`), modifiable à l'écran en phase 5.
38. **Mots de passe agents** (répond en partie au point 11) : mot de passe provisoire fixé par le superviseur, changement obligatoire à la première connexion. La remarque de l'agent est gardée dans l'historique du signalement.
39. **Non faits** : feuille de route PDF, chef d'équipe, distance parcourue, photo facultative sur « impossible », durée de trajet estimée, ajout ou retrait d'une étape d'une tournée planifiée (il faut l'annuler et la refaire).
40. **File d'envoi hors connexion** : si le serveur refuse un envoi (tournée annulée entre-temps, par exemple), il est abandonné, signalé à l'agent, et la fin de tournée en attente est retirée. Limite : si un coéquipier termine la tournée alors qu'un ramassage attend encore sur ce téléphone, la photo est perdue et le signalement reste « Validé ».
41. **Tas reporté** : tant qu'il est `impossible`, il n'est pas proposé comme doublon ; un habitant peut le signaler à nouveau.
42. **Tournée jamais démarrée** : le jour passé, ses signalements restent « Assignés » jusqu'à ce que le superviseur l'annule.

Hypothèses prises en phase 5, à confirmer :

43. **Droits** (répond au point 10) : Utilisateurs, Paramètres et Journal sont réservés à l'admin ; Statistiques est ouvert au superviseur (sa commune et le hors zone) et à l'admin.
44. **Push à la création** : l'habitant reçoit aussi « Signalement envoyé » à la création (`phase.md`). Push seulement avec une application construite (pas Expo Go) ; les accusés de réception d'Expo ne sont pas relus.
45. **Suspension et réactivation** : la réactivation remet à zéro le compteur de rejets. Un admin ne peut ni se suspendre, ni suspendre le dernier admin actif. L'admin ne modifie pas le profil ni le numéro d'un habitant.
46. **Comptes** : l'admin crée les superviseurs et les administrateurs avec un mot de passe provisoire, à changer à la première connexion web. Pas de changement de rôle.
47. **Statistiques** : portent sur les signalements créés dans la période (30 jours par défaut, un an au plus). Barres des délais : rouge au-delà de 3 jours, orange au-delà de 2. Le délai moyen n'est pas comparé à la période précédente.
48. **Exports CSV** : sans nom ni téléphone des habitants, mais avec commentaire, repère et position. Chaque export est journalisé.
49. **Rappels** : un signalement en attente depuis plus de 48 h déclenche chaque jour une notification aux superviseurs.
50. **Purge** : les photos (avant et après) sont supprimées `retention_photos_mois` mois après ramassage ; les autres statuts les gardent. Le journal d'audit n'est pas purgé : la conservation « 3 ans » (`securite.md` §6) demanderait de lever les déclencheurs.
51. **Graphiques** (répond au point 31) : SVG dessiné par le serveur, sans Chart.js.
52. **Non faits** : cloche de notifications web, « Supprimer mon compte » et anonymisation (point 19, mentionnée par la maquette web/11), évolution du délai (web/12).

## 6. Données de contrôle (tests de référence)

### 6.1 Score de priorité (voir `architecture.md` §5.1)

Paramètres par défaut : 5 points par jour d'ancienneté (plafond 14 jours), 10 points par confirmation (plafond 5), poids du type, bonus taille petit 0 / moyen 5 / gros 15.

| Cas | Ancienneté | Confirmations | Type (poids) | Taille | Score attendu |
|---|---|---|---|---|---|
| A | 6 jours | 2 | Caniveau bouché (20) | gros | 30 + 20 + 20 + 15 = **85** |
| B | 20 jours | 0 | Ordures ménagères (10) | moyen | 70 (plafond) + 0 + 10 + 5 = **85** |
| C | 1 jour | 0 | Gravats (5) | petit | 5 + 0 + 5 + 0 = **10** |

À score égal (A et B), le plus ancien passe en premier : **B avant A**.

### 6.2 Tournée optimisée (voir `architecture.md` §5.2)

Dépôt : 6.8190, -5.2740. Signalements validés de l'Équipe Nord :

| Référence | Quartier | Lat | Lng |
|---|---|---|---|
| SIG-2026-00046 | Dioulakro | 6.8290 | -5.2690 |
| SIG-2026-00044 | Morofè | 6.8350 | -5.2610 |
| SIG-2026-00047 | Assabou | 6.8330 | -5.2840 |
| SIG-2026-00045 | 220 Logements | 6.8240 | -5.2570 |
| SIG-2026-00053 | Dioulakro (marché) | 6.8275 | -5.2655 |

Résultats attendus (boucle dépôt → … → dépôt, distance de Haversine) :
- Plus proche voisin seul : 00046 → 00053 → 00044 → 00045 → 00047, **8,99 km** à vol d'oiseau (11,68 km estimés).
- Après 2-opt : **00045 → 00044 → 00053 → 00046 → 00047**, **8,27 km** à vol d'oiseau, **10,75 km estimés** (× 1,3). C'est l'optimum (vérifié par énumération des 120 ordres).

### 6.3 Doublon

SIG-2026-00055 (validé, Dioulakro) est en 6.8300, -5.2700. Un nouveau signalement en 6.83015, -5.27015 est à **23,5 m** : il doit être proposé comme doublon (seuil 30 m). Un signalement à plus de 30 m, ou un signalement déjà `ramasse`, ne l'est pas.

### 6.4 Taux de ramassage (phase 5)

8 signalements créés dans la période : 3 `ramasse` (après 1, 2 et 3 jours), 1 `valide`, 1 `assigne`, 1 `impossible`, 1 `rejete`, 1 `en_attente`.
Attendu : 8 signalés, 6 validés, 3 ramassés, **taux 50 %**, **délai moyen 2,0 j**, 1 rejeté ou doublon.

## 7. Glossaire métier

| Terme | Sens |
|---|---|
| Signalement | Déclaration d'un tas d'ordures par un habitant (photo, position, type). |
| Tas | Dépôt sauvage de déchets sur la voie publique, un terrain vague ou un caniveau. |
| Validation | Contrôle par le superviseur que le signalement est réel et non un doublon. |
| Doublon | Signalement d'un tas déjà signalé (même endroit, moins de 30 m). |
| Confirmation | Un autre habitant indique que le tas est « toujours là » ; la priorité monte. |
| Tournée | Liste ordonnée de signalements à ramasser par une équipe un jour donné. |
| Étape | Un signalement dans une tournée. |
| Dépôt | Point de départ et de retour du véhicule (garage, centre de transit). |
| Photo avant / après | Photo du constat (habitant) / preuve du ramassage (agent). |
| Taux de ramassage | Signalements ramassés ÷ signalements validés sur une période. |
| Délai moyen | Temps moyen entre le signalement et le ramassage. |

## 8. Journal des sessions

| Date | Qui | Ce qui a été fait | Suite |
|---|---|---|---|
| 10/12/2026 | Claude (dossier) | Création du dossier : mémoire, agents, architecture, base de données (19 tables, script testé sur MariaDB 10.11), cycle, phases, sécurité, 34 maquettes (14 web, 12 habitant, 8 agent). | Phase 1 : socle PHP MVC + base de données (voir `phase.md`). |
| 10/12/2026 | Claude Code | Phase 1 : base chargée sur MySQL 8 ; script déplacé dans `backend/database/` ; socle MVC, middlewares, `AuditService`, `GET /api/v1/referentiels`, connexion web (mot de passe + SMS simulé), `bin/cron.php init-admin` ; 18 tests PHPUnit OK. | Reste de la phase 0 (Git, VPS de test, projet Expo) et validation sur VPS ; puis phase 2. |
| 10/12/2026 | Claude Code | Phase 2 : services Photo, Quartier, Doublon, Priorité, Signalement ; routes habitant ; connexion SMS ; application Expo (écrans habitant 01–12) ; 33 tests PHPUnit OK, types et export Android OK. Pas encore essayé sur un téléphone. Push reporté à la phase 5. | Essai sur téléphone, « Supprimer mon compte », puis phase 3. |
| 10/12/2026 | Claude Code | Phase 3 : tableau de bord, liste filtrable, fiche avec décisions, carte Leaflet, quartiers et import GeoJSON ; suspension après trop de rejets ; 48 tests PHPUnit OK. Phase 2 commitée et poussée (branche `phase-2`). | Essai du back-office par Sniper, puis phase 4. |
| 10/12/2026 | Claude Code | Phase 4 : tournées optimisées (web/06 à 08), équipes et comptes agents (web/10), connexion et écrans agent (01 à 08) avec file d'envoi hors connexion ; migration `20261210_1200` ; correction : le motif d'une décision n'était pas enregistré dans l'historique depuis la phase 3 ; 66 tests PHPUnit OK, types et export Android OK. Écrans agent pas encore essayés sur un téléphone. | Essai agent sur téléphone, puis phase 5. |
| 10/12/2026 | Claude Code | Phase 5 : notifications push (envoi côté serveur, enregistrement du téléphone), statistiques et exports CSV (web/12), utilisateurs (web/11), paramètres (web/13), journal d'audit (web/14), changement de mot de passe web, tâches cron ; 82 tests PHPUnit OK, types, export Android et expo-doctor OK. Push jamais reçu sur un téléphone. | Compte Expo et Firebase pour essayer le push, puis phase 6. |
