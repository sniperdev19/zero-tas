# Phases — Zéro Tas

> Chaque phase correspond à un lot livrable (et, pour la série TikTok, à un ou plusieurs épisodes).
> **Une phase n'est close que lorsque le client (ou Sniper, tant qu'il n'y a pas de client) a validé sur le VPS de test.**
> Les durées sont indicatives pour un développeur à temps partiel.

| Phase | Objectif | Durée indicative |
|---|---|---|
| 0 | Cadrage et environnement | 3 jours |
| 1 | Socle backend et base de données | 1 semaine |
| 2 | Signalement côté habitant (API + mobile) | 2 semaines |
| 3 | Back-office : validation et carte | 1,5 semaine |
| 4 | Tournées optimisées et application agent | 2 semaines |
| 5 | Notifications, statistiques, administration | 1 semaine |
| 6 | Sécurité, tests de recette, mise en production | 1 semaine |

---

## Phase 0 — Cadrage et environnement

- **Contenu** : trancher les points ouverts bloquants (`memoire.md` §5 n°1, 3, 4) ; dépôt Git ; VPS de test (Ubuntu 24.04, Nginx, PHP 8.2, MariaDB) ; projet Expo créé.
- **Livrables** : dépôt Git avec `backend/` et `mobile/`, `.env.example`, VPS de test accessible en HTTPS.
- **Critères de sortie** : `https://test.<domaine>/` répond ; l'app Expo s'ouvre sur un téléphone ; base `zero_tas` chargée depuis `zero_tas.sql` sans erreur.

## Phase 1 — Socle backend et base de données *(épisode 3 de la série)*

- **Contenu** : `Core/` (Router, Request, Response, Database PDO, View, Validator, Session, Csrf), middlewares, format JSON normalisé, `AuditService`, gestion des erreurs et logs, connexion web (mot de passe + code SMS simulé en test).
- **Livrables** : squelette MVC, route `GET /api/v1/referentiels`, écran `web/01-connexion` fonctionnel, tests du routeur et du validateur.
- **Critères de sortie** : un appel sans jeton renvoie 401 JSON ; un POST web sans CSRF est refusé ; une erreur PHP n'affiche aucun détail à l'écran ; les tests passent.

## Phase 2 — Signalement côté habitant

- **Contenu** : connexion par code SMS ; `PhotoService`, `QuartierService`, `DoublonService`, `PrioriteService`, `SignalementService` ; routes habitant (§4.1) ; écrans mobiles habitant 01 à 12.
- **Livrables** : l'habitant s'inscrit, signale un tas avec photo et position, voit la liste et le suivi de ses signalements, confirme « toujours là ».
- **Critères de sortie** : `POST /signalements` renvoie **201** avec une référence `SIG-AAAA-NNNNN` ; photo sans EXIF stockée hors `public/` ; doublon détecté sur le cas `memoire.md` §6.3 ; score A/B/C conforme à §6.1 ; un habitant reçoit 404 sur le signalement d'un autre ; 6ᵉ signalement du jour refusé (409).

## Phase 3 — Back-office : validation et carte

- **Contenu** : tableau de bord, liste filtrable, détail avec valider / rejeter / doublon, carte Leaflet des signalements ouverts, gestion des quartiers (import GeoJSON).
- **Livrables** : écrans `web/02` à `web/05` et `web/09`.
- **Critères de sortie** : chaque changement de statut crée une ligne `historique_statuts` et une ligne `journal_audit` ; un rejet sans motif est refusé ; la carte affiche les marqueurs aux bonnes couleurs par type.

## Phase 4 — Tournées optimisées et application agent

- **Contenu** : `TourneeService` (sélection par priorité, optimisation PPV + 2-opt), écrans `web/06` à `web/08` et `web/10` ; écrans mobiles agent 01 à 08 (tournée, carte, fait avec photo, impossible avec motif, file d'envoi si réseau coupé).
- **Livrables** : le superviseur crée une tournée optimisée ; l'agent la suit et la termine.
- **Critères de sortie** : ordre et distance conformes à `memoire.md` §6.2 ; un signalement ne peut être dans deux tournées actives ; « fait » sans photo refusé ; un agent ne voit que la tournée de son équipe.

## Phase 5 — Notifications, statistiques, administration

- **Contenu** : push Expo (création, validation, ramassage), écran notifications mobile, statistiques et export CSV, utilisateurs, paramètres, journal d'audit, tâches cron.
- **Livrables** : écrans `web/11` à `web/14`, `bin/cron.php`.
- **Critères de sortie** : l'habitant reçoit un push au ramassage ; le taux de ramassage affiché correspond à un calcul manuel sur les données de test ; le journal d'audit refuse modification et suppression ; le cron s'exécute et journalise.

## Phase 6 — Sécurité, recette, mise en production

- **Contenu** : revue de sécurité complète (checklist `securite.md` §8), recette avec le client sur le VPS de test, VPS de production, sauvegardes, publication de l'app (Play Store en priorité, App Store ensuite).
- **Livrables** : VPS de production, sauvegardes automatiques vérifiées, APK / AAB signé, guide utilisateur court (habitant, agent, superviseur).
- **Critères de sortie** : checklist §8 cochée ; restauration d'une sauvegarde testée ; procès-verbal de recette signé (ou validation de Sniper) ; app disponible sur le Play Store.
