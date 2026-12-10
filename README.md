# Zéro Tas

**Signaler un tas d'ordures avec une photo, le faire ramasser, et le suivre jusqu'au bout.**

Les habitants signalent un tas avec une photo et leur position. Le service de propreté valide les signalements, planifie des tournées optimisées, et l'agent confirme chaque ramassage par une photo.

Projet n°1 de la série « 50 projets » de Sniper ([@sniper.dev](https://www.tiktok.com/@sniper.dev)), thème « Gestion des déchets ». Cas d'étude : la commune de Yamoussoukro. Le nom « Zéro Tas » est provisoire.

![Tableau de bord (maquette)](maquettes/web/02-tableau-de-bord.png)

## Ce que fait la version 1

- **Habitant (mobile)** : connexion par code SMS, signalement avec photo et GPS, détection des doublons, suivi du statut.
- **Agent (mobile)** : tournée du jour, itinéraire, ramassage confirmé par une photo.
- **Superviseur et administrateur (web)** : validation, carte, tournées optimisées, quartiers, équipes, statistiques, journal d'audit.

Le score de priorité et l'optimisation des tournées (plus proche voisin puis 2-opt) sont des algorithmes, pas un modèle entraîné.

## Stack

| Couche | Choix |
|---|---|
| Backend | PHP 8.2 natif, architecture MVC maison |
| Base de données | MySQL 8 |
| Back-office web | Vues PHP, Leaflet, Chart.js |
| Mobile | React Native avec Expo |

Les écrans et la carte du back-office ne sont pas tous codés : voir l'avancement.

## Avancement

| Phase | Contenu | État |
|---|---|---|
| 1 | Socle backend et base de données | Fait en local, à valider sur un serveur de test |
| 2 | Signalement côté habitant | Codé, à essayer sur un téléphone |
| 3 | Back-office : validation et carte | Fait en local, à valider |
| 4 | Tournées et application agent | Codé et testé en local ; application agent à essayer sur un téléphone |
| 5 | Notifications, statistiques, administration | À venir |
| 6 | Sécurité, recette, mise en production | À venir |

## Démarrer

Voir [backend/README.md](backend/README.md) pour le serveur et ses tests, [mobile/README.md](mobile/README.md) pour l'application.

## Documentation

| Fichier | Contenu |
|---|---|
| [memoire.md](memoire.md) | Décisions, points ouverts, journal |
| [architecture.md](architecture.md) | Couches, routes, services, statuts |
| [base-de-donnees.md](base-de-donnees.md) | Dictionnaire des tables |
| [cycle.md](cycle.md) | Cycle d'une requête et cycle de travail |
| [phase.md](phase.md) | Découpage en phases et critères de sortie |
| [securite.md](securite.md) | Authentification, droits, données personnelles |
| [agent.md](agent.md) | Règles de travail de l'agent de code |
| [maquettes/](maquettes/) | 14 écrans web, 12 habitant, 8 agent |
