import { Feather } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Bouton, Texte } from '../../src/components/ui';
import { couleurs } from '../../src/theme';

export default function Bienvenue() {
  const router = useRouter();
  return (
    <SafeAreaView style={styles.page}>
      <View style={styles.marque}>
        <View style={styles.logo}>
          <Feather name="map-pin" size={26} color={couleurs.blanc} />
        </View>
        <View>
          <Texte poids="gras" taille={22}>Zéro Tas</Texte>
          <Texte couleur={couleurs.gris}>Ma ville propre</Texte>
        </View>
      </View>
      <View style={{ flex: 1 }} />
      <Texte poids="gras" taille={30}>Un tas d'ordures ?</Texte>
      <Texte poids="gras" taille={30} couleur={couleurs.vert}>Signale-le en 2 clics.</Texte>
      <Texte taille={15} couleur={couleurs.gris} style={{ marginVertical: 16, lineHeight: 23 }}>
        Prends une photo, ta position est ajoutée toute seule. Les équipes de ramassage s'en occupent et tu es prévenu quand c'est propre.
      </Texte>
      <Bouton titre="Commencer" onPress={() => router.push('/telephone')} />
      <Bouton titre="Je suis un agent de ramassage" variante="lien" onPress={() => router.push('/agent')} />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc, padding: 24 },
  marque: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  logo: { width: 48, height: 48, borderRadius: 12, backgroundColor: couleurs.vert, alignItems: 'center', justifyContent: 'center' },
});
