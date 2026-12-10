import { useRouter } from 'expo-router';
import { Image } from 'expo-image';
import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { photoAvant } from '../../../src/api/agent';
import { Envois, itineraire } from '../../../src/components/agent';
import { CarteHtml } from '../../../src/components/Carte';
import { pageTournee } from '../../../src/components/pageTournee';
import { Bouton, Texte } from '../../../src/components/ui';
import { distance, distanceAffichee, useMaPosition } from '../../../src/position';
import { useTournee } from '../../../src/store/tournee';
import { couleurs } from '../../../src/theme';

const STATUTS = { planifiee: 'Planifiée', en_cours: 'En cours', terminee: 'Terminée' };

export default function TourneeDuJour() {
  const router = useRouter();
  const { journee, chargement, actualiser, ajouter } = useTournee();
  const position = useMaPosition();
  const [rafraichit, setRafraichit] = useState(false);
  const tournee = journee?.tournee ?? null;
  const prochaine = tournee?.etapes.find((e) => e.statut === 'a_faire');
  const traitees = tournee?.etapes.filter((e) => e.statut !== 'a_faire').length ?? 0;

  // La carte n'est redessinee que quand les etapes changent ou que la premiere position arrive.
  const etats = tournee?.etapes.map((e) => `${e.id}:${e.statut}`).join() ?? '';
  const html = useMemo(
    () => (journee?.tournee ? pageTournee(journee, position) : null),
    [etats, position !== null],
  );

  // Photos gardees sur le telephone pour les consulter sans reseau.
  useEffect(() => {
    for (const e of journee?.tournee?.etapes ?? []) {
      const source = photoAvant(e.signalement.id);
      void Image.prefetch(source.uri, { headers: source.headers, cachePolicy: 'disk' }).catch(() => {});
    }
  }, [tournee?.id]);

  async function tirer() {
    setRafraichit(true);
    await actualiser();
    setRafraichit(false);
  }

  return (
    <SafeAreaView style={styles.page} edges={['top']}>
      <ScrollView refreshControl={<RefreshControl refreshing={rafraichit} onRefresh={tirer} />}>
        <View style={styles.titre}>
          <Texte poids="gras" taille={20} style={{ flex: 1 }}>{journee?.equipe?.nom ?? 'Ma tournée'}</Texte>
          {tournee && <Texte poids="demi" couleur={couleurs.vert}>{STATUTS[tournee.statut]}</Texte>}
        </View>
        {html && <CarteHtml html={html} hauteur={300} />}
        <View style={styles.corps}>
          <Envois />
          {chargement && <ActivityIndicator color={couleurs.vert} />}
          {!chargement && !tournee && (
            <Texte couleur={couleurs.gris}>Aucune tournée pour toi aujourd'hui. Tire vers le bas pour actualiser.</Texte>
          )}
          {tournee && (
            <>
              <Texte poids="gras" taille={16}>{tournee.reference}</Texte>
              <Texte couleur={couleurs.gris}>
                {traitees} / {tournee.etapes.length} étapes · {String(tournee.distance_km).replace('.', ',')} km estimés
              </Texte>
              <View style={styles.barre}>
                <View style={[styles.avance, { width: `${(100 * traitees) / Math.max(1, tournee.etapes.length)}%` }]} />
              </View>
            </>
          )}
          {tournee?.statut === 'planifiee' && (
            <Bouton titre="Démarrer la tournée" onPress={() => void ajouter({ type: 'demarrer', tourneeId: tournee.id })} />
          )}
          {tournee?.statut === 'en_cours' && prochaine && (
            <View style={styles.carte}>
              <Texte couleur={couleurs.gris} taille={12}>Prochaine étape · n° {prochaine.ordre}</Texte>
              <Texte poids="gras" taille={16}>{prochaine.signalement.quartier ?? prochaine.signalement.reference}</Texte>
              <Texte>{prochaine.signalement.type}{prochaine.signalement.repere ? ` · ${prochaine.signalement.repere}` : ''}</Texte>
              {position && (
                <Texte couleur={couleurs.gris}>À {distanceAffichee(distance(position, prochaine.signalement))} à vol d'oiseau</Texte>
              )}
              <View style={{ gap: 8, marginTop: 10 }}>
                <Bouton titre="Ouvrir l'étape" onPress={() => router.push(`/etape/${prochaine.id}`)} />
                <Bouton titre="Itinéraire" variante="contour" onPress={() => void itineraire(prochaine)} />
              </View>
            </View>
          )}
          {tournee?.statut === 'en_cours' && !prochaine && (
            <Bouton titre="Terminer la tournée" onPress={() => router.push('/etapes')} />
          )}
          {tournee?.statut === 'terminee' && <Bouton titre="Voir le bilan" onPress={() => router.push('/fin')} />}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  titre: { flexDirection: 'row', alignItems: 'center', padding: 16 },
  corps: { padding: 16, gap: 8 },
  barre: { height: 8, borderRadius: 8, backgroundColor: couleurs.fond, overflow: 'hidden' },
  avance: { height: 8, backgroundColor: couleurs.vert },
  carte: { borderWidth: 1, borderColor: couleurs.bord, borderRadius: 14, padding: 14, marginTop: 6 },
});
