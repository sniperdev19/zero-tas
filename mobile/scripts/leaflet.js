// Copie Leaflet dans l'application (aucun script charge depuis un CDN) : `npm run leaflet`.
const fs = require('fs');

const lire = (f) => fs.readFileSync(require.resolve(`leaflet/dist/${f}`), 'utf8');
const js = lire('leaflet.js').replace(/\n\/\/# sourceMappingURL=.*\s*$/, '');

fs.writeFileSync(
  'src/components/leaflet.genere.ts',
  `// Genere par scripts/leaflet.js : ne pas modifier. Leaflet, licence BSD-2.
export const LEAFLET_JS = ${JSON.stringify(js)};
export const LEAFLET_CSS = ${JSON.stringify(lire('leaflet.css'))};
`,
);
