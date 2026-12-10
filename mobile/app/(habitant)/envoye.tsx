import { Feather } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { sourcePhoto } from '../../src/api/endpoints';
import { Badge, Bouton, Texte } from '../../src/components/ui';
import { couleurs } from '../../src/theme';

export default function Envoye() {
  const router = useRouter();
  const p = useLocalSearchParams<{ id: string; reference: string; type: string; quartier: string }>();

  return (
    <SafeAreaView style={styles.page}>
      <View style={styles.centre}>
        <View style={styles.coche}>
          <Feather name="check" size={60} color={couleurs.blanc} />
        </View>
        <Texte poids="gras" taille={26}>Merci, c'est signalé !</Texte>
        <Texte couleur={couleurs.gris} style={{ textAlign: 'center' }}>
          Ton signalement va être vérifié, puis ajouté à une tournée de ramassage.
        </Texte>
        <View style={styles.carte}>
          <Image source={sourcePhoto(Number(p.id))} style={styles.vignette} />
          <View style={{ flex: 1, gap: 4 }}>
            <Texte poids="gras">{p.reference}</Texte>
            <Texte couleur={couleurs.gris} taille={12}>{[p.type, p.quartier].filter(Boolean).join(' · ')}</Texte>
            <Badge statut="en_attente" />
          </View>
        </View>
      </View>
      <Bouton
        titre="Suivre mon signalement"
        onPress={() => router.replace({ pathname: '/signalement/[id]', params: { id: p.id } })}
      />
      <Bouton titre="Retour à l'accueil" variante="lien" onPress={() => router.dismissTo('/accueil')} />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc, padding: 24 },
  centre: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 16 },
  coche: { width: 120, height: 120, borderRadius: 60, backgroundColor: couleurs.vert, alignItems: 'center', justifyContent: 'center' },
  carte: { alignSelf: 'stretch', flexDirection: 'row', gap: 12, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 16, padding: 14 },
  vignette: { width: 70, height: 70, borderRadius: 12 },
});
