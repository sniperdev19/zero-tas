import type { Journee } from '../api/agent';
import type { Point } from '../position';
import { couleurs } from '../theme';
import { LEAFLET_CSS, LEAFLET_JS } from './leaflet.genere';

const COULEURS = { a_faire: '#2563EB', fait: couleurs.vert, impossible: '#B45309' };

/** Itineraire depuis le depot, ou une seule etape quand etapeId est donne. */
export function pageTournee(journee: Journee, moi: Point | null, etapeId?: number): string {
  const etapes = journee.tournee?.etapes ?? [];
  const seule = etapeId !== undefined;
  const donnees = JSON.stringify({
    depot: seule ? null : [journee.depot.lat, journee.depot.lng],
    moi: moi ? [moi.latitude, moi.longitude] : null,
    points: etapes
      .filter((e) => !seule || e.id === etapeId)
      .map((e) => ({
        point: [e.signalement.latitude, e.signalement.longitude],
        rang: String(e.ordre),
        couleur: COULEURS[e.statut],
      })),
  }).replace(/</g, '\\u003c');

  return `<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<style>${LEAFLET_CSS}
html, body, #carte { height: 100%; margin: 0; }
.leaflet-marker-icon.rang { display: flex; align-items: center; justify-content: center; font: 700 12px sans-serif; color: #fff; border: 2px solid #fff; border-radius: 50%; }</style>
</head>
<body>
<div id="carte"></div>
<script>${LEAFLET_JS}</script>
<script>
var d = ${donnees};
var carte = L.map('carte', { zoomControl: false });
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
  maxZoom: 19,
  attribution: '&copy; les contributeurs <a href="https://www.openstreetmap.org/copyright">d\\'OpenStreetMap</a>'
}).addTo(carte);
function marque(point, texte, couleur) {
  var contenu = document.createElement('span');
  contenu.textContent = texte;
  var m = L.marker(point, { icon: L.divIcon({ html: contenu, className: 'rang', iconSize: [28, 28] }) }).addTo(carte);
  m.getElement().style.background = couleur;
}
var cadre = d.points.map(function (p) { return p.point; });
if (d.depot) {
  var boucle = [d.depot].concat(cadre, [d.depot]);
  L.polyline(boucle, { color: '${couleurs.vert}', weight: 4, opacity: 0.7 }).addTo(carte);
  marque(d.depot, 'D', '${couleurs.encre}');
  cadre = boucle;
}
d.points.forEach(function (p) { marque(p.point, p.rang, p.couleur); });
if (d.moi) {
  L.circleMarker(d.moi, { radius: 8, color: '#fff', weight: 3, fillColor: '${couleurs.orange}', fillOpacity: 1 }).addTo(carte);
  cadre = cadre.concat([d.moi]);
}
if (cadre.length) carte.fitBounds(cadre, { padding: [30, 30], maxZoom: 17 });
else carte.setView([6.8222, -5.2718], 14);
</script>
</body>
</html>`;
}
