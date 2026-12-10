import { Image } from 'expo-image';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useMemo } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { photoAvant } from '../../../src/api/agent';
import { itineraire, TAILLES } from '../../../src/components/agent';
import { CarteHtml } from '../../../src/components/Carte';
import { pageTournee } from '../../../src/components/pageTournee';
import { Bouton, Entete, Texte } from '../../../src/components/ui';
import { ilYA } from '../../../src/format';
import { useTournee } from '../../../src/store/tournee';
import { couleurs } from '../../../src/theme';

export default function DetailEtape() {
  const router = useRouter();
  const { id } = useLocalSearchParams<{ id: string }>();
  const { journee } = useTournee();
  const etape = journee?.tournee?.etapes.find((e) => e.id === Number(id));

  const carte = useMemo(
    () => (journee && etape ? pageTournee(journee, null, etape.id) : ''),
    [etape?.id, etape?.statut],
  );

  if (!journee || !etape) {
    return (
      <SafeAreaView style={styles.page}>
        <Entete titre="Étape" />
        <Texte style={{ padding: 16 }}>Cette étape n'est plus dans ta tournée.</Texte>
      </SafeAreaView>
    );
  }
  const s = etape.signalement;
  const aTraiter = journee.tournee?.statut === 'en_cours' && etape.statut === 'a_faire';

  return (
    <SafeAreaView style={styles.page}>
      <Entete titre={`Étape ${etape.ordre} · ${s.reference}`} />
      <ScrollView>
        <Image source={photoAvant(s.id)} cachePolicy="disk" style={styles.photo} contentFit="cover" />
        <View style={styles.corps}>
          <Texte poids="gras" taille={18}>{s.type}</Texte>
          <Texte>{s.quartier ?? 'Hors zone'} · {s.latitude.toFixed(5)}, {s.longitude.toFixed(5)}</Texte>
          {!!s.repere && <Texte>Repère : {s.repere}</Texte>}
          {!!s.commentaire && <Texte couleur={couleurs.gris}>« {s.commentaire} »</Texte>}
          <Texte couleur={couleurs.gris}>
            {TAILLES[s.taille]} · priorité {s.priorite} · {ilYA(s.cree_le)} · {s.nb_confirmations} confirmation(s)
          </Texte>
          {etape.statut === 'fait' && <Texte poids="demi" couleur={couleurs.vert}>Ramassé</Texte>}
          {etape.statut === 'impossible' && <Texte poids="demi" couleur="#B45309">Impossible : {etape.motif}</Texte>}
        </View>
        <CarteHtml html={carte} hauteur={180} />
        <View style={styles.actions}>
          {aTraiter && <Bouton titre="Ramassé — prendre la photo" onPress={() => router.push(`/ramasse/${etape.id}`)} />}
          <Bouton titre="Itinéraire" variante="contour" onPress={() => void itineraire(etape)} />
          {aTraiter && <Bouton titre="Impossible" variante="lien" onPress={() => router.push(`/impossible/${etape.id}`)} />}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  photo: { width: '100%', height: 220, backgroundColor: couleurs.fond },
  corps: { padding: 16, gap: 4 },
  actions: { padding: 16, gap: 8 },
});
