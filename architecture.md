# Architecture — Zéro Tas

## 1. Stack et versions

| Couche | Choix | Version |
|---|---|---|
| Serveur web | Nginx + PHP-FPM | Nginx 1.24, PHP 8.2+ |
| Backend | PHP **natif**, MVC maison (routeur, contrôleurs, modèles PDO, vues) | — |
| Dépendances PHP (Composer) | `vlucas/phpdotenv` (configuration), `intervention/image` (compression photos), `phpunit/phpunit` (tests) | dernières stables |
| Base de données | MySQL 8 ou MariaDB 10.6+ | `utf8mb4_unicode_ci` |
| Back-office web | Vues PHP + CSS maison, **Leaflet** (carte OSM), **Chart.js** (graphiques) | Leaflet 1.9, Chart.js 4 |
| Mobile | **React Native avec Expo** (une app, deux espaces : habitant et agent) | Expo SDK stable |
| Modules mobiles | `expo-camera`, `expo-location`, `expo-notifications`, `expo-secure-store`, `expo-image-manipulator`, `react-native-webview` (carte Leaflet) | — |
| Services externes | SMS (fournisseur à choisir), Expo Push, tuiles OpenStreetMap, OSRM (option) | — |
| Hébergement | **VPS de test** + **VPS de production** (Ubuntu 24.04 LTS) | — |

## 2. Architecture en couches

```
 ┌──────────────────────────┐      ┌──────────────────────────────┐
 │  App mobile React Native │      │  Navigateur (back-office)    │
 │  habitant · agent        │      │  superviseur · admin         │
 └────────────┬─────────────┘      └──────────────┬───────────────┘
        HTTPS │ JSON + Bearer                HTTPS│ HTML + session + CSRF
 ┌────────────▼────────────────────────────────────▼───────────────┐
 │  public/index.php  →  Router  →  Middlewares (auth, rôle, CSRF, │
 │                                   limite de débit, en-têtes)    │
 ├──────────────────────────────────────────────────────────────────┤
 │  CONTRÔLEURS   Api/*  (JSON)            Web/*  (vues PHP)        │
 ├──────────────────────────────────────────────────────────────────┤
 │  SERVICES MÉTIER  SignalementService · PrioriteService ·         │
 │  DoublonService · TourneeService · QuartierService ·             │
 │  PhotoService · NotificationService · AuthService · AuditService │
 ├──────────────────────────────────────────────────────────────────┤
 │  MODÈLES (PDO, requêtes préparées, transactions)                 │
 ├──────────────────────────────────────────────────────────────────┤
 │  MySQL / MariaDB         storage/photos (hors dossier public)    │
 └──────────────────────────────────────────────────────────────────┘
        ▲ cron (bin/cron.php) : priorités, rappels, purge, sauvegarde
```

Règle : **le contrôleur ne contient pas de règle métier**. Il valide l'entrée, appelle un service, renvoie la vue ou le JSON.

## 3. Arborescence du code

```
zero-tas/
├── backend/
│   ├── public/                 # seul dossier exposé par Nginx
│   │   ├── index.php           # point d'entrée unique
│   │   └── assets/ (css, js, img)
│   ├── app/
│   │   ├── Core/               # Router, Request, Response, View, Database, Session, Csrf, Validator, Env
│   │   ├── Middleware/         # AuthWeb, AuthApi, Role, Csrf, RateLimit, SecurityHeaders
│   │   ├── Controllers/
│   │   │   ├── Api/            # AuthController, SignalementController, AgentController, NotificationController, ReferentielController
│   │   │   └── Web/            # AuthController, DashboardController, SignalementController, CarteController,
│   │   │                       # TourneeController, QuartierController, EquipeController, UtilisateurController,
│   │   │                       # StatistiqueController, ParametreController, AuditController
│   │   ├── Models/             # Utilisateur, Signalement, Photo, Quartier, Equipe, Tournee, Etape, Notification, Parametre, Audit
│   │   ├── Services/           # (voir §5)
│   │   └── Views/              # layouts/, auth/, dashboard/, signalements/, carte/, tournees/, quartiers/, equipes/, ...
│   ├── config/                 # routes.php, app.php
│   ├── database/
│   │   ├── zero_tas.sql
│   │   └── migrations/
│   ├── storage/                # photos/, logs/, cache/  (non public, droits 750)
│   ├── bin/cron.php
│   ├── tests/                  # Unit/ (services), Api/ (routes)
│   ├── .env.example
│   └── composer.json
└── mobile/
    ├── app/                    # expo-router
    │   ├── (auth)/             # bienvenue, telephone, code
    │   ├── (habitant)/         # accueil, signaler, mes-signalements, signalement/[id], notifications, profil
    │   └── (agent)/            # tournee, etapes, historique, agent-profil, etape/[id], ramasse/[id], impossible/[id], fin
    ├── src/api/                # client.ts (fetch + jeton), endpoints.ts
    ├── src/components/         # Bouton, CarteSignalement, BadgeStatut, Carte, ...
    ├── src/store/              # session, file d'envoi locale
    └── app.json
```

## 4. Routes par module

### 4.1 API mobile (`/api/v1`, JSON, jeton Bearer)

| Méthode | Route | Rôle | Rôle de la route |
|---|---|---|---|
| POST | `/auth/code` | public | Envoie un code SMS au numéro (limite 3/heure/numéro). |
| POST | `/auth/verifier` | public | Vérifie le code, crée le compte habitant si besoin, renvoie le jeton. |
| POST | `/auth/connexion` | public | Connexion agent : téléphone + mot de passe → jeton. |
| POST | `/auth/mot-de-passe` | agent | Change le mot de passe, ferme les autres sessions, renvoie un nouveau jeton. |
| POST | `/auth/deconnexion` | connecté | Révoque le jeton ; désactive le jeton push transmis. |
| GET | `/moi` · PATCH `/moi` | connecté | Profil (nom, prénoms, quartier). |
| GET | `/referentiels` | connecté | Types de déchets, quartiers, paramètres utiles à l'app. |
| POST | `/signalements/verifier-doublon` | habitant | Renvoie les signalements ouverts à moins de 30 m. |
| POST | `/signalements` | habitant | Crée un signalement (multipart : photo + champs). 201. |
| GET | `/signalements/miens` | habitant | Liste paginée de ses signalements. |
| GET | `/signalements/{id}` | habitant (auteur) | Détail + historique des statuts. 404 si autre auteur. |
| GET | `/signalements/{id}/photo?type=avant\|apres` | habitant | La sienne, ou la photo avant d'un tas ouvert déjà validé. |
| POST | `/signalements/{id}/confirmer` | habitant | « Toujours là » (une fois par habitant). |
| GET | `/signalements/proches?lat=&lng=` | habitant | Signalements ouverts à moins de 500 m (carte de l'accueil). |
| GET | `/agent/tournee-du-jour` | agent | Tournée de son équipe, étapes ordonnées. |
| POST | `/agent/tournees/{id}/demarrer` | agent | Passe la tournée en `en_cours`. |
| POST | `/agent/etapes/{id}/fait` | agent | Photo après obligatoire → étape `fait`, signalement `ramasse`. |
| POST | `/agent/etapes/{id}/impossible` | agent | Motif obligatoire → étape `impossible`, signalement `impossible`. |
| POST | `/agent/tournees/{id}/terminer` | agent | Clôture la tournée ; les étapes non traitées redeviennent à planifier. |
| GET | `/agent/signalements/{id}/photo?type=avant\|apres` | agent | Photo d'un signalement des tournées de son équipe. |
| GET | `/agent/bilan` | agent | Chiffres du mois et dernières tournées de l'équipe. |
| GET | `/notifications` · POST `/notifications/{id}/lu` · POST `/notifications/lu` (tout lire) | connecté | Notifications de l'utilisateur. |
| POST | `/appareils` | connecté | Enregistre le jeton push. |

Format des réponses : `{ "ok": true, "data": … }` ou `{ "ok": false, "erreur": { "code": "…", "message": "…", "champs": {…} } }`.

### 4.2 Back-office web (session + CSRF)

| Route | Rôle | Écran (maquette) |
|---|---|---|
| `GET/POST /connexion`, `/connexion/code` | public | `web/01-connexion` |
| `POST /deconnexion` | connecté | — |
| `GET/POST /mot-de-passe` (obligatoire après un mot de passe provisoire) | connecté | — |
| `GET /` | superviseur, admin | `web/02-tableau-de-bord` |
| `GET /signalements` (filtres statut, quartier, type, dates) | superviseur, admin | `web/03-signalements` |
| `GET /signalements/{id}`, `…/photo` | superviseur, admin | `web/04-detail-signalement` |
| `POST /signalements/{id}/valider`, `…/rejeter`, `…/doublon` | superviseur | `web/04-detail-signalement` |
| `POST /signalements/{id}/revalider` (après « impossible ») | superviseur | `web/04-detail-signalement` |
| `GET /carte`, `/carte/donnees` (JSON) | superviseur, admin | `web/05-carte` |
| `GET /tournees` ; `GET/POST /tournees/nouvelle` | superviseur | `web/06-tournees`, `web/07-nouvelle-tournee` |
| `GET /tournees/{id}` ; `POST …/planifier`, `…/annuler` | superviseur | `web/08-detail-tournee` |
| `GET /quartiers`, `/quartiers/donnees` ; `POST /quartiers`, `/quartiers/{id}`, `/quartiers/importer` | admin (superviseur en lecture) | `web/09-quartiers` |
| `GET/POST /equipes`, `POST /equipes/{id}`, `/equipes/{id}/agents` | superviseur, admin | `web/10-equipes` |
| `POST /agents/{id}/mot-de-passe`, `/agents/{id}/statut` | superviseur, admin | `web/10-equipes` |
| `GET/POST /utilisateurs` ; `POST /utilisateurs/{id}`, `…/statut`, `…/mot-de-passe` | admin | `web/11-utilisateurs` |
| `GET /statistiques` ; `GET /statistiques/export.csv` | superviseur, admin | `web/12-statistiques` |
| `GET/POST /parametres` ; `POST /parametres/types`, `/parametres/types/{id}` | admin | `web/13-parametres` |
| `GET /journal` ; `GET /journal/export.csv` | admin | `web/14-journal-audit` |

## 5. Services métier

### 5.1 PrioriteService — score de priorité

```php
// Recalculé à la validation, à chaque confirmation et chaque nuit (cron).
public function calculer(array $s, array $p): int
{
    $jours  = (new DateTime($s['cree_le']))->diff(new DateTime('today'))->days;
    $score  = min($jours, (int)$p['priorite_plafond_jours']) * (int)$p['priorite_points_par_jour'];
    $score += min((int)$s['nb_confirmations'], (int)$p['priorite_plafond_confirmations'])
              * (int)$p['priorite_points_confirmation'];
    $score += (int)$s['poids_priorite'];                         // du type de déchets
    $score += json_decode($p['priorite_bonus_taille'], true)[$s['taille']] ?? 0;
    return $score;
}
// Tri : score décroissant, puis cree_le croissant (le plus ancien d'abord).
```
Contrôle : `memoire.md` §6.1 (A = 85, B = 85, C = 10 ; B avant A).

### 5.2 TourneeService — tournée optimisée

L'ordre de passage est calculé par `ItineraireService` (service pur) ; `TourneeService` gère la préparation et l'exécution.

1. Le superviseur choisit l'équipe et la date. Le service propose les signalements `valide` des quartiers de l'équipe, triés par priorité, dans la limite de `equipes.capacite_signalements`.
2. **Optimisation** : plus proche voisin depuis le dépôt, puis amélioration **2-opt** jusqu'à ce qu'aucun échange ne raccourcisse la boucle.

```php
public function optimiser(array $depot, array $points): array   // $points : [id => [lat, lng]]
{
    $route = []; $courant = $depot; $reste = $points;
    while ($reste) {                                           // 1. plus proche voisin
        $id = array_key_first($reste); $min = INF;
        foreach ($reste as $k => $pt) { $d = Geo::haversine($courant, $pt); if ($d < $min) { $min = $d; $id = $k; } }
        $route[] = $id; $courant = $reste[$id]; unset($reste[$id]);
    }
    $ameliore = true;                                          // 2. 2-opt
    while ($ameliore) {
        $ameliore = false;
        for ($i = 0; $i < count($route) - 1; $i++)
            for ($j = $i + 1; $j < count($route); $j++) {
                $essai = array_merge(array_slice($route, 0, $i),
                                     array_reverse(array_slice($route, $i, $j - $i + 1)),
                                     array_slice($route, $j + 1));
                if ($this->longueur($depot, $essai, $points) < $this->longueur($depot, $route, $points) - 1e-9) {
                    $route = $essai; $ameliore = true;
                }
            }
    }
    return $route;          // distance estimée = longueur × 1,3 (facteur route), voir memoire.md §5 n°5
}
```
Contrôle : `memoire.md` §6.2 (ordre 00045 → 00044 → 00053 → 00046 → 00047, 10,75 km estimés).

3. Un signalement ajouté à une tournée `planifiee` passe en `assigne` ; il ne peut appartenir qu'à une seule tournée active.

### 5.3 Autres services

| Service | Rôle |
|---|---|
| `DoublonService` | Cherche les signalements ouverts (`en_attente`, `valide`, `assigne`) de moins de `fenetre_doublon_jours` à moins de `rayon_doublon_m` (Haversine, préfiltre par boîte lat/lng sur l'index `idx_sig_geo`). |
| `QuartierService` | Déduit le quartier d'une position : point dans le polygone GeoJSON (ray casting) ; à défaut, centre le plus proche à moins de 1,5 km ; sinon `NULL` (hors zone, signalé au superviseur). |
| `SignalementService` | Création (limite journalière, référence, quartier, doublon, photo, historique), changements de statut (seul point d'entrée, transaction + historique + audit + notification). |
| `PhotoService` | Vérifie le vrai type (finfo), refuse > 5 Mo, ré-encode en JPEG 1600 px max qualité 80 (supprime les métadonnées EXIF, dont la position du téléphone), nom aléatoire, stockage hors `public/`, lecture via un contrôleur qui vérifie les droits. |
| `NotificationService` | Écrit `notifications`, envoie le push (Expo) ; SMS seulement pour les codes. |
| `AuthService` | Codes SMS (hachés, 5 min, 5 essais), mots de passe Argon2id, jetons API (SHA-256 en base), verrouillage. |
| `AuditService` | Écrit `journal_audit` (ancienne et nouvelle valeur) pour toute action sensible. |
| `StatistiqueService` | Taux de ramassage, délai moyen, signalements par quartier et par type, export CSV. |

## 6. Statuts

**Signalement** (`signalements.statut`)

```
en_attente ──valider──▶ valide ──ajout à une tournée planifiée──▶ assigne ──agent : fait──▶ ramasse
     │                    ▲                                          │
     ├──rejeter──▶ rejete │                                          └──agent : impossible──▶ impossible
     └──doublon──▶ doublon└────────── tournée annulée / étape retirée ◀──────────────────────────┘ (re-valider)
```

| Statut | Libellé affiché à l'habitant |
|---|---|
| `en_attente` | Envoyé, en cours de vérification |
| `valide` | Validé, en attente de ramassage |
| `assigne` | Prévu dans une tournée |
| `ramasse` | Ramassé ✔ |
| `rejete` | Non retenu (motif) |
| `doublon` | Déjà signalé — rattaché au signalement d'origine |
| `impossible` | Ramassage reporté (motif) |

**Tournée** : `brouillon` → `planifiee` → `en_cours` → `terminee` (ou `annulee`). **Étape** : `a_faire` → `fait` | `impossible`.

## 7. Conventions

- **Nommage** : tables et colonnes en `snake_case` français sans accents ; classes PHP en `PascalCase` (`SignalementService`) ; méthodes en `camelCase` ; composants React en `PascalCase`.
- **Références** : signalement `SIG-AAAA-NNNNN` (ex. SIG-2026-00058), tournée `TRN-AAAA-NNNN` (ex. TRN-2026-0012), numérotation annuelle, générée dans la transaction de création.
- **Dates** : stockées en `DATETIME` UTC (Abidjan = UTC+0), affichées `JJ/MM/AAAA HH:MM` ; « il y a 2 h » dans l'app mobile.
- **Téléphones** : stockés au format `+225XXXXXXXXXX` (10 chiffres après l'indicatif), affichés `07 00 00 00 05`.
- **Montants** (si besoin plus tard) : entiers en FCFA, affichés `25 000 FCFA`.
- **Coordonnées** : `DECIMAL(9,6)` (précision ~10 cm), ordre toujours latitude puis longitude.
- **Configuration** : tout secret dans `.env` (jamais commité), voir `securite.md`.
