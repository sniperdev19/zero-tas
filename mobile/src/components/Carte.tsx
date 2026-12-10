import { useMemo } from 'react';
import { Linking } from 'react-native';
import { WebView } from 'react-native-webview';

import { API_URL } from '../api/client';
import type { Position, Voisin } from '../api/endpoints';
import { pageCarte } from './pageCarte';

// OpenStreetMap refuse les clients anonymes : la page porte l'adresse de notre serveur
// (en-tete Referer) et la vue ajoute le nom de l'application a son identite.
const ORIGINE = API_URL.match(/^https?:\/\/[^/]+/)?.[0] ?? '';

/** Fond OpenStreetMap (Leaflet) autour de la position, avec les tas ouverts. */
export function Carte({ position, tas }: { position: Position; tas: Voisin[] }) {
  const html = useMemo(() => pageCarte(position, tas), [position, tas]);

  return <CarteHtml html={html} />;
}

/** Page Leaflet affichee dans une WebView. */
export function CarteHtml({ html, hauteur = 220 }: { html: string; hauteur?: number }) {
  return (
    <WebView
      style={{ height: hauteur, flexGrow: 0 }}
      source={{ html, baseUrl: `${ORIGINE}/` }}
      applicationNameForUserAgent="ZeroTas/1.0"
      nestedScrollEnabled
      onShouldStartLoadWithRequest={({ url }) => {
        // La page ne navigue nulle part ; le lien d'attribution s'ouvre dans le navigateur.
        if (url.startsWith('https://www.openstreetmap.org/')) {
          void Linking.openURL(url);
          return false;
        }
        return url === `${ORIGINE}/` || url.startsWith('about:') || url.startsWith('data:');
      }}
    />
  );
}
