'use strict';

(() => {
    const CENTRE = [6.8222, -5.2718]; // Yamoussoukro
    const STATUTS = { en_attente: '#F08714', valide: '#2563EB', assigne: '#7C3AED', impossible: '#B45309', ramasse: '#00965A' };
    const PALETTE = ['#2563EB', '#F08714', '#7C3AED', '#00965A', '#E11D48', '#0891B2', '#B45309', '#4CAF50'];

    // Les textes du serveur passent toujours par textContent, jamais par du HTML.
    const element = (balise, texte, classe) => {
        const e = document.createElement(balise);
        if (texte !== undefined) e.textContent = texte;
        if (classe) e.className = classe;
        return e;
    };
    const repere = (point, remplissage, contour = '#fff') =>
        L.circleMarker(point, { radius: 9, weight: 3, color: contour, fillColor: remplissage, fillOpacity: 1 });
    const charger = (url) =>
        fetch(url, { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((r) => (r.ok ? r.data : []));

    const infobulle = (s) => {
        const boite = element('div', undefined, 'infobulle');
        const photo = element('img');
        photo.src = s.photo;
        photo.alt = '';
        const lien = element('a', 'Ouvrir', 'btn plein large');
        lien.href = s.lien;
        boite.append(
            photo,
            element('strong', s.reference),
            element('span', s.libelle_statut, `badge s-${s.statut}`),
            element('p', `${s.quartier} · ${s.type} · ${s.age}`),
            lien,
        );
        return boite;
    };

    const dessiner = {
        signalements(carte, div, apercu = false) {
            const couche = L.layerGroup().addTo(carte);
            const formulaire = apercu ? null : document.getElementById('filtres-carte');
            let points = [];
            const afficher = () => {
                const statuts = formulaire
                    ? [...formulaire.querySelectorAll('[name=statut]:checked')].map((c) => c.value)
                    : ['en_attente', 'valide', 'assigne', 'impossible'];
                const quartier = formulaire?.elements.quartier.value;
                couche.clearLayers();
                points
                    .filter((s) => statuts.includes(s.statut) && (!quartier || String(s.quartier_id) === quartier))
                    .forEach((s) => repere([s.lat, s.lng], s.couleur, STATUTS[s.statut])
                        .bindPopup(() => infobulle(s), { minWidth: 230 })
                        .addTo(couche));
            };
            formulaire?.addEventListener('change', afficher);
            formulaire?.addEventListener('reset', () => setTimeout(afficher));
            charger(div.dataset.source).then((donnees) => {
                points = donnees;
                afficher();
            });
        },
        apercu(carte, div) {
            this.signalements(carte, div, true);
        },
        detail(carte, div) {
            const ici = [Number(div.dataset.lat), Number(div.dataset.lng)];
            carte.setView(ici, 18);
            L.circle(ici, { radius: Number(div.dataset.rayon), color: '#00965A', weight: 1, dashArray: '6', fillOpacity: 0.1 }).addTo(carte);
            JSON.parse(div.dataset.voisins).forEach((v) => repere([v.lat, v.lng], '#667080')
                .bindTooltip(element('span', v.reference))
                .addTo(carte));
            repere(ici, div.dataset.couleur, '#1b1d22').addTo(carte);
        },
        tournee(carte, div) {
            const { depot, points } = JSON.parse(div.dataset.trajet);
            const marque = (p, texte, classe, nom) => L.marker([p.lat, p.lng], {
                icon: L.divIcon({ html: element('span', texte), className: `rang ${classe}`, iconSize: [28, 28] }),
                title: nom,
            }).addTo(carte);
            const boucle = [depot, ...points, depot].map((p) => [p.lat, p.lng]);
            const trace = L.polyline(boucle, { color: '#00965A', weight: 4, opacity: 0.7 }).addTo(carte);
            marque(depot, 'D', 'depot', depot.nom);
            points.forEach((p) => marque(p, p.rang, p.etat, p.reference));
            carte.fitBounds(trace.getBounds(), { padding: [30, 30] });
        },
        quartiers(carte, div) {
            charger(div.dataset.source).then((quartiers) => {
                const tout = L.featureGroup().addTo(carte);
                quartiers.forEach((q, i) => {
                    const couleur = PALETTE[i % PALETTE.length];
                    const forme = q.contour
                        ? L.geoJSON(q.contour, { style: { color: couleur, weight: 2, dashArray: '6', fillOpacity: 0.15 } })
                        : repere([q.lat, q.lng], couleur);
                    forme.bindTooltip(element('span', q.nom), { permanent: true, direction: q.contour ? 'center' : 'top' }).addTo(tout);
                });
                if (quartiers.length) carte.fitBounds(tout.getBounds(), { padding: [30, 30] });
            });
        },
    };

    document.querySelectorAll('[data-carte]').forEach((div) => {
        const carte = L.map(div).setView(CENTRE, 14);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; les contributeurs <a href="https://www.openstreetmap.org/copyright">d’OpenStreetMap</a>',
        }).addTo(carte);
        dessiner[div.dataset.carte](carte, div);
    });
})();
