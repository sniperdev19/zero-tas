import { Feather } from '@expo/vector-icons';
import { Image } from 'expo-image';
import * as Location from 'expo-location';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../../src/api/client';
import { confirmer, proches, sourcePhoto, type Position, type Voisin } from '../../../src/api/endpoints';
import { Carte } from '../../../src/components/Carte';
import { Bouton, Texte } from '../../../src/components/ui';
import { ilYA } from '../../../src/format';
import { useSession } from '../../../src/store/session';
import { couleurs } from '../../../src/theme';

export default function Accueil() {
  const router = useRouter();
  const { utilisateur, rafraichir } = useSession();
  const [position, setPosition] = useState<Position | null>(null);
  const [tas, setTas] = useState<Voisin[]>([]);
  const [info, setInfo] = useState('Recherche de ta position…');

  const charger = useCallback(async () => {
    try {
      await rafraichir();
      const { granted } = await Location.requestForegroundPermissionsAsync();
      if (!granted) return setInfo('Autorise la position pour voir les tas autour de toi.');
      const { coords } = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      const ici = { latitude: coords.latitude, longitude: coords.longitude, precision: coords.accuracy };
      setPosition(ici);
      setTas(await proches(ici));
    } catch (e) {
      setInfo(message(e));
    }
  }, [rafraichir]);

  useFocusEffect(useCallback(() => void charger(), [charger]));

  const voisin = tas.find((t) => !t.est_le_mien && !t.deja_confirme);

  async function toujoursLa(id: number) {
    try {
      await confirmer(id);
      Alert.alert('Merci !', 'Ta confirmation fait remonter la priorité de ce tas.');
      await charger();
    } catch (e) {
      Alert.alert('Impossible de confirmer', message(e));
    }
  }

  const totaux = utilisateur?.totaux;

  return (
    <SafeAreaView style={styles.page} edges={['top']}>
      <ScrollView contentContainerStyle={{ padding: 20, gap: 16 }}>
        <View style={styles.haut}>
          <View style={{ flex: 1 }}>
            <Texte couleur={couleurs.gris}>Bonjour 👋</Texte>
            <Texte poids="gras" taille={22}>{utilisateur?.prenoms || 'voisin'}</Texte>
          </View>
          <Pressable accessibilityLabel="Notifications" style={styles.cloche} onPress={() => router.push('/notifications')}>
            <Feather name="bell" size={22} color={couleurs.encre} />
            {!!utilisateur?.notifications_non_lues && <View style={styles.point} />}
          </Pressable>
        </View>

        <View style={styles.appel}>
          <Texte poids="gras" taille={19} couleur={couleurs.blanc}>Tu vois un tas d'ordures ?</Texte>
          <Texte couleur={couleurs.blanc} style={{ marginBottom: 14 }}>Photo + position, et c'est signalé.</Texte>
          <Bouton variante="contour" titre="Signaler un tas" onPress={() => router.push('/signaler')} />
        </View>

        <View style={styles.chiffres}>
          {([['signalés', totaux?.total, couleurs.encre], ['ramassés', totaux?.ramasses, couleurs.vert], ['en cours', totaux?.en_cours, couleurs.orange]] as const).map(
            ([libelle, valeur, couleur]) => (
              <View key={libelle} style={styles.chiffre}>
                <Texte poids="gras" taille={24} couleur={couleur}>{valeur ?? '–'}</Texte>
                <Texte couleur={couleurs.gris} taille={12}>{libelle}</Texte>
              </View>
            ),
          )}
        </View>

        <Texte poids="gras" taille={17}>Autour de toi · 500 m</Texte>
        {position ? (
          <View style={styles.bloc}>
            <Carte position={position} tas={tas} />
            {voisin ? (
              <View style={styles.voisin}>
                {voisin.a_photo && <Image source={sourcePhoto(voisin.id)} style={styles.vignette} />}
                <View style={{ flex: 1 }}>
                  <Texte poids="demi">Tas signalé à {voisin.distance_m} m</Texte>
                  <Texte couleur={couleurs.gris} taille={12}>{voisin.type} · {ilYA(voisin.cree_le)}</Texte>
                </View>
                <Pressable style={styles.petitBouton} onPress={() => toujoursLa(voisin.id)}>
                  <Texte poids="gras" taille={12}>Toujours là ?</Texte>
                </Pressable>
              </View>
            ) : (
              <Texte couleur={couleurs.gris} style={{ padding: 14 }}>Aucun tas à confirmer près de toi.</Texte>
            )}
          </View>
        ) : (
          <Texte couleur={couleurs.gris}>{info}</Texte>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.fond },
  haut: { flexDirection: 'row', alignItems: 'center' },
  cloche: { width: 46, height: 46, borderRadius: 14, borderWidth: 1, borderColor: couleurs.bord, backgroundColor: couleurs.blanc, alignItems: 'center', justifyContent: 'center' },
  point: { position: 'absolute', top: 11, right: 12, width: 9, height: 9, borderRadius: 5, backgroundColor: couleurs.rouge },
  appel: { backgroundColor: couleurs.vert, borderRadius: 20, padding: 20 },
  chiffres: { flexDirection: 'row', gap: 10 },
  chiffre: { flex: 1, backgroundColor: couleurs.blanc, borderRadius: 14, borderWidth: 1, borderColor: couleurs.bord, padding: 14 },
  bloc: { backgroundColor: couleurs.blanc, borderRadius: 16, borderWidth: 1, borderColor: couleurs.bord, overflow: 'hidden' },
  voisin: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12 },
  vignette: { width: 46, height: 46, borderRadius: 10 },
  petitBouton: { borderWidth: 1, borderColor: couleurs.bord, borderRadius: 10, padding: 10 },
});
