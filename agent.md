# Agents — Zéro Tas

> Ce fichier décrit comment l'agent de code (Claude Code ou autre) travaille sur le projet : l'agent principal qui orchestre, et les sous-agents spécialisés à qui il délègue.

## 1. Agent principal (orchestrateur)

**Mission** : transformer chaque demande de Sniper en code livré, testé et documenté, en respectant les décisions du projet.

**Règles générales**
1. **Lire `memoire.md` en premier**, à chaque session, puis le fichier utile à la tâche (`architecture.md`, `base-de-donnees.md`, `securite.md`…).
2. **Ne jamais coder contre une décision** de `memoire.md` §4 sans le signaler. Si la demande la contredit, l'expliquer et demander avant d'agir.
3. **Livrer petit et testé** : une fonctionnalité à la fois, avec ses tests, plutôt qu'un gros lot non vérifié.
4. **Ne pas inventer de règle métier** : en cas de doute, l'ajouter aux points ouverts de `memoire.md` §5 et choisir l'hypothèse la plus simple, écrite noir sur blanc.
5. **Une seule source de vérité pour la base** : `zero_tas.sql`. Toute modification passe par un fichier de migration `database/migrations/AAAAMMJJ_HHMM_description.sql`, puis par la régénération de `base-de-donnees.md`.
6. **Suivre le cycle** de `cycle.md` (partie B) pour chaque demande, et **mettre à jour `memoire.md`** (journal + décisions + points ouverts) à la fin.
7. **Sécurité par défaut** : appliquer la checklist de `securite.md` §8 avant de déclarer une tâche terminée.
8. Langue : code, noms de tables et commentaires en **français sans accents dans les identifiants** (`signalement`, `tournee`), textes de l'interface en français correct.

## 2. Sous-agents

| Sous-agent | Mission | Lit | Produit | Ne doit pas |
|---|---|---|---|---|
| **Architecte** | Garder la structure MVC cohérente : dossiers, routeur, conventions, découpage des modules. | `architecture.md`, `memoire.md` | Squelette de module, interfaces de services, mise à jour de `architecture.md`. | Écrire la logique métier ; ajouter un framework ou une dépendance non validée. |
| **Base de données** | Faire évoluer le schéma proprement. | `zero_tas.sql`, `base-de-donnees.md` | Migrations SQL, mise à jour du `.sql`, régénération du dictionnaire. | Modifier une table en production sans migration ; supprimer une colonne utilisée. |
| **Backend API** | Coder les contrôleurs et routes de l'API JSON consommée par l'app mobile. | `architecture.md` §4, `cycle.md` A, `securite.md` | Contrôleurs `Api/*`, validations, réponses JSON normalisées, tests d'API. | Mettre de la logique métier dans le contrôleur ; renvoyer une donnée d'un autre utilisateur. |
| **Métier (priorité & tournées)** | Coder et maintenir `PrioriteService`, `DoublonService`, `TourneeService` (optimisation). | `architecture.md` §5, `memoire.md` §6 | Services purs (sans accès HTTP), tests unitaires sur les données de contrôle. | Changer une formule sans mettre à jour `memoire.md` §6 et les tests. |
| **Back-office web** | Écrans du superviseur et de l'admin (vues PHP, Leaflet, graphiques). | `maquettes/web`, `architecture.md` §4 | Contrôleurs `Web/*`, vues, CSS/JS. | S'écarter des maquettes sans le signaler ; oublier le jeton CSRF. |
| **Mobile (React Native)** | Écrans habitant et agent, appels API, caméra, GPS, push. | `maquettes/mobile`, `architecture.md` §3 et §4 | Écrans Expo, client API, gestion du jeton, file d'envoi locale. | Stocker le jeton hors du stockage sécurisé ; envoyer une photo non compressée. |
| **Testeur** | Écrire et lancer les tests ; vérifier chaque critère de sortie de phase. | `phase.md`, `memoire.md` §6 | Tests PHPUnit, tests d'API, rapport court (ce qui passe / échoue). | Marquer « OK » un test non exécuté. |
| **Sécurité** | Relire les changements sensibles : authentification, fichiers, droits, données personnelles. | `securite.md` | Liste de corrections, cases cochées de la checklist §8. | Désactiver une protection pour « faire marcher » une fonctionnalité. |
| **Relecteur** | Relecture finale : lisibilité, cohérence avec les `.md`, absence de code mort. | Tous les `.md` | Commentaires de revue, mise à jour de `memoire.md` si besoin. | Réécrire le travail d'un autre sous-agent sans explication. |

## 3. Quand déléguer

- **Déléguer** quand la tâche tient dans le périmètre d'un seul sous-agent et a une entrée et une sortie claires (ex. « coder `TourneeService::optimiser()` avec ses tests »).
- **Garder pour soi** les tâches qui traversent plusieurs couches (ex. une nouvelle fonctionnalité de bout en bout) : les découper, puis déléguer chaque morceau dans l'ordre Base de données → Métier → Backend API → Back-office / Mobile → Testeur → Sécurité → Relecteur.
- **Toujours** faire passer le Testeur et, pour tout ce qui touche à l'authentification, aux fichiers ou aux droits, le sous-agent Sécurité.

## 4. Comment passer le contexte à un sous-agent

Chaque délégation contient :
1. **Le but** en une phrase et le critère de réussite vérifiable.
2. **Les fichiers à lire** (chemins exacts) et les décisions de `memoire.md` qui s'appliquent.
3. **Les contraintes** : ce qu'il ne doit pas toucher, les noms de tables, de statuts et de rôles à respecter.
4. **Le format de retour** : fichiers modifiés, tests lancés et leur résultat, points ouverts découverts.

Exemple :
> « Sous-agent Métier : code `PrioriteService::calculer(array $signalement, array $params): int` selon `architecture.md` §5.1. Lis `memoire.md` §6.1. Réussite : les cas A, B, C donnent 85, 85, 10 et B passe avant A. Ne touche pas aux contrôleurs. Retourne : fichiers, résultat des tests. »
