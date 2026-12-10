import type { Position, Voisin } from '../api/endpoints';
import { couleurs } from '../theme';
import { LEAFLET_CSS, LEAFLET_JS } from './leaflet.genere';

/** Page HTML de la carte. Les textes venant du serveur passent par JSON puis textContent. */
export function pageCarte(position: Position, tas: Voisin[]): string {
  const donnees = JSON.stringify({
    ici: [position.latitude, position.longitude],
    tas: tas.map((t) => ({
      point: [t.latitude, t.longitude],
      couleur: t.couleur_hex,
      texte: `${t.type} · à ${t.distance_m} m`,
    })),
  }).replace(/</g, '\\u003c');

  return `<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<style>${LEAFLET_CSS}
html, body, #carte { height: 100%; margin: 0; }</style>
</head>
<body>
<div id="carte"></div>
<script>${LEAFLET_JS}</script>
<script>
var d = ${donnees};
var carte = L.map('carte', { zoomControl: false }).setView(d.ici, 16);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
  maxZoom: 19,
  attribution: '&copy; les contributeurs <a href="https://www.openstreetmap.org/copyright">d\\'OpenStreetMap</a>'
}).addTo(carte);
L.circle(d.ici, { radius: 500, color: '${couleurs.vert}', weight: 1, dashArray: '6', fillOpacity: 0.08 }).addTo(carte);
L.circleMarker(d.ici, { radius: 8, color: '#fff', weight: 3, fillColor: '#2563EB', fillOpacity: 1 }).addTo(carte);
d.tas.forEach(function (t) {
  var texte = document.createElement('span');
  texte.textContent = t.texte;
  L.circleMarker(t.point, { radius: 10, color: '#fff', weight: 3, fillColor: t.couleur, fillOpacity: 1 })
    .bindPopup(texte)
    .addTo(carte);
});
</script>
</body>
</html>`;
}
