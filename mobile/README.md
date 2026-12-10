# Zéro Tas — application mobile

React Native avec Expo (SDK 58). Les écrans habitant 01 à 12 suivent `maquettes/mobile/habitant/`.
L'espace agent s'ouvre par « Je suis un agent de ramassage » sur l'écran d'accueil (mot de passe provisoire donné par le superviseur) ; ses envois sont gardés sur le téléphone quand le réseau manque.

## Configurer

1. `npm install`
2. Copier `.env.example` en `.env` et mettre l'adresse IP du PC qui héberge le backend
   (`ipconfig`, carte Wi-Fi). `localhost` ne marche pas depuis un téléphone.

## Rendre le backend joignable depuis le téléphone

Le téléphone et le PC doivent être sur le même réseau Wi-Fi.

WAMP refuse par défaut les autres machines (`Require local` dans le vhost). Le plus simple, sans
toucher à WAMP, est de lancer le serveur de PHP depuis `backend/` :

```
D:\wamp64\bin\php\php8.2.0\php.exe -d upload_max_filesize=6M -d post_max_size=8M -S 0.0.0.0:8000 -t public public/index.php
```

puis dans `mobile/.env` (relancer Expo après tout changement) : `EXPO_PUBLIC_API_URL=http://ADRESSE_IP_DU_PC:8000/api/v1`.
Autoriser PHP dans le pare-feu Windows (réseau privé seulement) si la demande s'affiche.

## Lancer

```
npx expo start
```

Ouvrir avec Expo Go (même version de SDK que le projet). En local (`SMS_DRIVER=log`), le code de
connexion est écrit dans `backend/storage/logs/sms.log`.

## Carte

La carte est une page Leaflet affichée dans une WebView (`src/components/Carte.tsx`). Leaflet est copié
dans `src/components/leaflet.genere.ts` ; après une mise à jour du paquet : `npm run leaflet`.

## Vérifier

```
npm run typecheck
npx expo-doctor
npx expo export --platform android
```

## Avant de publier un APK

- Les tuiles de `tile.openstreetmap.org` ne sont pas prévues pour un usage intensif : choisir un
  fournisseur de tuiles.
- L'API doit être en HTTPS.
