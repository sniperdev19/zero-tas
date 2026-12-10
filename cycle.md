# Cycles — Zéro Tas

## A. Cycle d'une requête

Chaque requête (API mobile ou back-office web) suit les mêmes étapes :

| # | Étape | Où | Ce qui se passe |
|---|---|---|---|
| 1 | Entrée | `public/index.php` | Chargement de `.env`, démarrage de la session (web seulement), création de `Request`. |
| 2 | Routage | `Core/Router` | La route est trouvée dans `config/routes.php` (sinon 404 JSON ou page 404). |
| 3 | Filtres | `Middleware/*` | Limite de débit → authentification (session web ou jeton Bearer) → contrôle du **rôle** → **CSRF** pour tout POST web. |
| 4 | Contrôleur | `Controllers/Api` ou `Web` | Valide les champs (`Validator`), refuse tôt (422) ; aucune règle métier ici. |
| 5 | Règles métier | `Services/*` | Vérifie la **portée** (ce dossier appartient-il à l'utilisateur ?), les statuts autorisés, les limites. |
| 6 | Service | `Services/*` | Calculs (priorité, doublon, quartier, itinéraire), traitement des photos. |
| 7 | Modèle + transaction | `Models/*` (PDO) | Requêtes préparées dans une transaction : la ligne, l'historique et le journal sont écrits ensemble ou pas du tout. |
| 8 | Journal | `AuditService` | Ancienne et nouvelle valeur dans `journal_audit`. |
| 9 | Notifications | `NotificationService` | Après validation de la transaction (jamais avant) : ligne `notifications` + push. |
| 10 | Réponse | `Response` | JSON normalisé ou vue PHP ; échappement de toutes les sorties. |
| 11 | En-têtes | `SecurityHeaders` | HSTS, CSP, X-Content-Type-Options, X-Frame-Options, Referrer-Policy. |

### Exemple 1 — L'habitant envoie un signalement (`POST /api/v1/signalements`)

| # | Étape | Détail |
|---|---|---|
| 3 | Filtres | Jeton valide, rôle `habitant`, limite de débit API. |
| 4 | Contrôleur | Photo présente, `latitude`/`longitude` valides, `type_dechet_id` actif, `taille` ∈ {petit, moyen, gros}, commentaire ≤ 500 caractères. |
| 5 | Règles | Moins de 5 signalements aujourd'hui ; compte non suspendu. |
| 6 | Services | `PhotoService` ré-encode la photo ; `QuartierService` trouve « Dioulakro » ; `DoublonService` : aucun tas ouvert à moins de 30 m (sinon l'app a déjà proposé « toujours là ») ; `PrioriteService` calcule le score initial. |
| 7 | Transaction | `signalements` (référence SIG-2026-00058, statut `en_attente`) + `signalement_photos` (avant) + `historique_statuts` (NULL → en_attente). |
| 8 | Journal | `signalement.creer`. |
| 9 | Notifications | Superviseur de la commune : « Nouveau signalement à Dioulakro ». |
| 10 | Réponse | **201** `{ ok: true, data: { id, reference: "SIG-2026-00058", statut: "en_attente" } }`. |

### Exemple 2 — L'agent confirme un ramassage (`POST /api/v1/agent/etapes/{id}/fait`)

| # | Étape | Détail |
|---|---|---|
| 3 | Filtres | Jeton valide, rôle `agent`. |
| 5 | Règles | L'étape appartient à une tournée **de son équipe**, en `en_cours`, étape `a_faire` (sinon 404 ou 409). |
| 6 | Services | Photo après ré-encodée. |
| 7 | Transaction | Étape `fait` ; signalement `ramasse`, `ramasse_par`, `ramasse_le` ; photo `apres` ; historique `assigne → ramasse`. |
| 9 | Notifications | Habitant auteur **et** habitants qui ont confirmé : « Ton signalement SIG-2026-00046 a été ramassé. Merci ! ». |
| 10 | Réponse | 200 avec l'étape suivante de la tournée. |

### Exemple 3 — Tâche planifiée (cron, chaque nuit à 02:00)

1. `bin/cron.php priorites` : recalcule `score_priorite` de tous les signalements `valide` et `assigne`.
2. `bin/cron.php rappels` : signale au superviseur les signalements `en_attente` depuis plus de 48 h.
3. `bin/cron.php purge` : supprime les codes SMS expirés, les jetons expirés, les photos des signalements ramassés depuis plus de `retention_photos_mois`.
4. Chaque exécution écrit une ligne `journal_audit` (auteur NULL = système) et un fichier dans `storage/logs/cron-AAAA-MM-JJ.log`.

### Codes de réponse

| Situation | API (JSON) | Web |
|---|---|---|
| Non connecté / jeton expiré | **401** `non_authentifie` | Redirection vers `/connexion` |
| Rôle non autorisé | **403** `acces_refuse` | Page 403 |
| Dossier d'un autre utilisateur ou inexistant | **404** `introuvable` (ne jamais révéler qu'il existe) | Page 404 |
| Champ invalide | **422** `validation` + `champs` | Formulaire réaffiché avec erreurs |
| Règle métier violée (statut, limite, déjà confirmé) | **409** `regle_metier` + message clair | Message d'alerte |
| Trop de requêtes | **429** `trop_de_requetes` | Page 429 |
| Erreur serveur | **500** `erreur_serveur` (aucun détail technique ; détail dans `storage/logs`) | Page 500 |

---

## B. Cycle de traitement d'une demande par l'agent de code

| # | Étape | Ce que fait l'agent |
|---|---|---|
| 1 | **Lire** | `memoire.md` en entier, puis les fichiers liés à la demande (`architecture.md`, `base-de-donnees.md`, maquette concernée). |
| 2 | **Comprendre** | Reformuler la demande en une phrase + le critère de réussite vérifiable. |
| 3 | **Vérifier** | La demande respecte-t-elle les décisions (`memoire.md` §4) et la phase en cours (`phase.md`) ? Sinon, le dire et demander avant d'agir. |
| 4 | **Planifier** | Découper en petites étapes, choisir les sous-agents (`agent.md` §3), lister les fichiers touchés. |
| 5 | **Exécuter** | Coder étape par étape ; migration SQL si le schéma change. |
| 6 | **Tester** | Tests unitaires et d'API ; données de contrôle de `memoire.md` §6 pour toute formule ; checklist `securite.md` §8. |
| 7 | **Livrer** | Résumé court : ce qui a été fait, fichiers modifiés, tests et résultats, ce qui reste. |
| 8 | **Mettre à jour la mémoire** | Ligne dans le journal des sessions, nouvelles décisions, points ouverts ajoutés ou fermés ; régénérer `base-de-donnees.md` si le schéma a changé. |
