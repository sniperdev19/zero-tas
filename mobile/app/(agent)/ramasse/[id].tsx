import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { photoAvant } from '../../../src/api/agent';
import { Bouton, Entete, Texte } from '../../../src/components/ui';
import { compresser } from '../../../src/photo';
import { distance, distanceAffichee, useMaPosition } from '../../../src/position';
import { useTournee } from '../../../src/store/tournee';
import { couleurs, police } from '../../../src/theme';

export default function Ramasse() {
  const router = useRouter();
  const { id } = useLocalSearchParams<{ id: string }>();
  const { journee, ajouter } = useTournee();
  const position = useMaPosition();
  const [photo, setPhoto] = useState<string | null>(null);
  const [remarque, setRemarque] = useState('');
  const [occupe, setOccupe] = useState(false);
  const [erreur, setErreur] = useState('');
  const etape = journee?.tournee?.etapes.find((e) => e.id === Number(id));

  async function photographier() {
    setErreur('');
    try {
      const { granted } = await ImagePicker.requestCameraPermissionsAsync();
      if (!granted) return setErreur("Autorise l'appareil photo pour confirmer le ramassage.");
      const prise = await ImagePicker.launchCameraAsync({ quality: 1 });
      if (prise.canceled) return;
      const { uri, width } = prise.assets[0];
      setPhoto(await compresser(uri, width));
    } catch {
      setErreur("La photo n'a pas pu être prise.");
    }
  }

  async function valider() {
    if (!photo || !etape) return;
    setOccupe(true);
    try {
      await ajouter({ type: 'fait', etapeId: etape.id, photo, remarque: remarque.trim(), reference: etape.signalement.reference });
      router.dismissTo('/tournee');
    } catch {
      setErreur("Impossible d'enregistrer la photo sur le téléphone.");
      setOccupe(false);
    }
  }

  return (
    <SafeAreaView style={styles.page}>
      <Entete titre="Confirmer le ramassage" />
      <ScrollView contentContainerStyle={{ padding: 16, gap: 10 }} keyboardShouldPersistTaps="handled">
        <View style={styles.paire}>
          <View style={styles.vue}>
            <Texte poids="demi">Avant</Texte>
            {etape && <Image source={photoAvant(etape.signalement.id)} cachePolicy="disk" style={styles.image} contentFit="cover" />}
          </View>
          <View style={styles.vue}>
            <Texte poids="demi">Après</Texte>
            <Pressable accessibilityLabel="Prendre la photo après ramassage" onPress={photographier}>
              {photo ? (
                <Image source={{ uri: photo }} style={styles.image} contentFit="cover" />
              ) : (
                <View style={[styles.image, styles.vide]}>
                  <Texte couleur={couleurs.gris}>Toucher pour photographier</Texte>
                </View>
              )}
            </Pressable>
          </View>
        </View>
        {position && etape && (
          <Texte couleur={couleurs.gris}>Tu es à {distanceAffichee(distance(position, etape.signalement))} du signalement.</Texte>
        )}
        <TextInput
          accessibilityLabel="Remarque (facultative)"
          placeholder="Remarque (facultative)"
          style={styles.champ}
          maxLength={255}
          value={remarque}
          onChangeText={setRemarque}
        />
        <Texte couleur={couleurs.gris} taille={12}>
          Pas de réseau ? La photo est gardée et envoyée dès que la connexion revient.
        </Texte>
        {!!erreur && <Texte couleur={couleurs.rouge}>{erreur}</Texte>}
        {!photo && <Bouton titre="Prendre la photo" variante="contour" onPress={photographier} />}
        <Bouton titre="Valider : ramassé" onPress={valider} occupe={occupe} desactive={!photo || !etape} />
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  paire: { flexDirection: 'row', gap: 10 },
  vue: { flex: 1, gap: 6 },
  image: { width: '100%', height: 170, borderRadius: 12, backgroundColor: couleurs.fond },
  vide: { alignItems: 'center', justifyContent: 'center', borderWidth: 2, borderStyle: 'dashed', borderColor: couleurs.bord, padding: 8 },
  champ: { height: 52, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, paddingHorizontal: 14, fontFamily: police.normal },
});
