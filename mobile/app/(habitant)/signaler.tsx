import { Feather } from '@expo/vector-icons';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import * as Location from 'expo-location';
import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import type { Position } from '../../src/api/endpoints';
import { Bouton, Texte } from '../../src/components/ui';
import { garderBrouillon } from '../../src/store/brouillon';
import { couleurs } from '../../src/theme';

/** Compression avant envoi : 1600 px de large au plus, JPEG. */
async function compresser(uri: string, largeur: number): Promise<string> {
  const traitement = ImageManipulator.manipulate(uri);
  if (largeur > 1600) traitement.resize({ width: 1600 });
  const image = await traitement.renderAsync();
  return (await image.saveAsync({ format: SaveFormat.JPEG, compress: 0.8 })).uri;
}

export default function Signaler() {
  const router = useRouter();
  const camera = useRef<CameraView>(null);
  const [permission, demander] = useCameraPermissions();
  const [position, setPosition] = useState<Position | null>(null);
  const [occupe, setOccupe] = useState(false);
  const [flash, setFlash] = useState(false);
  const [face, setFace] = useState<'back' | 'front'>('back');

  useEffect(() => {
    (async () => {
      const { granted } = await Location.requestForegroundPermissionsAsync();
      if (!granted) return;
      const { coords } = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High });
      setPosition({ latitude: coords.latitude, longitude: coords.longitude, precision: coords.accuracy });
    })().catch(() => {});
  }, []);

  async function continuer(prendre: () => Promise<{ uri: string; width: number } | null>) {
    setOccupe(true);
    try {
      const photo = await prendre();
      if (!photo) return;
      garderBrouillon({ photo: await compresser(photo.uri, photo.width), position });
      router.replace('/formulaire');
    } catch {
      Alert.alert('Photo', "La photo n'a pas pu être préparée. Réessaie.");
    } finally {
      setOccupe(false);
    }
  }

  const photographier = () => continuer(async () => (await camera.current?.takePictureAsync()) ?? null);
  const choisir = () =>
    continuer(async () => {
      const choix = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'] });
      return choix.canceled ? null : choix.assets[0];
    });

  if (!permission) return <View style={styles.page} />;

  if (!permission.granted) {
    return (
      <SafeAreaView style={[styles.page, { justifyContent: 'center', padding: 24, gap: 12 }]}>
        <Texte couleur={couleurs.blanc} style={{ textAlign: 'center' }}>
          La caméra est nécessaire pour photographier le tas.
        </Texte>
        <Bouton titre="Autoriser la caméra" onPress={() => void demander()} />
        <Bouton titre="Choisir une photo" variante="contour" onPress={choisir} occupe={occupe} />
        <Bouton titre="Annuler" variante="lien" onPress={() => router.back()} />
      </SafeAreaView>
    );
  }

  return (
    <View style={styles.page}>
      <CameraView ref={camera} style={StyleSheet.absoluteFill} facing={face} flash={flash ? 'on' : 'off'} />
      <SafeAreaView style={styles.calque}>
        <View style={styles.commandes}>
          <Pressable accessibilityLabel="Fermer" style={styles.rond} onPress={() => router.back()}>
            <Feather name="x" size={22} color={couleurs.blanc} />
          </Pressable>
          <Pressable
            accessibilityLabel="Flash"
            accessibilityState={{ selected: flash }}
            style={[styles.rond, flash && { backgroundColor: couleurs.vert }]}
            onPress={() => setFlash(!flash)}
          >
            <Feather name={flash ? 'zap' : 'zap-off'} size={22} color={couleurs.blanc} />
          </Pressable>
        </View>
        <View style={styles.bulle}>
          <Texte poids="demi" couleur={couleurs.blanc}>Cadre bien le tas, sans personne dans la photo</Texte>
        </View>
        <View style={styles.cadre} />
        <View style={[styles.bulle, { backgroundColor: position ? couleurs.vert : 'rgba(0,0,0,0.6)' }]}>
          <Texte poids="demi" couleur={couleurs.blanc}>
            {position ? `Position trouvée · ± ${Math.round(position.precision ?? 0)} m` : 'Recherche de la position…'}
          </Texte>
        </View>
        <View style={styles.commandes}>
          <Pressable accessibilityLabel="Choisir dans la galerie" style={styles.rond} onPress={choisir} disabled={occupe}>
            <Feather name="image" size={22} color={couleurs.blanc} />
          </Pressable>
          <Pressable
            accessibilityLabel="Prendre la photo"
            style={[styles.declencheur, occupe && { opacity: 0.5 }]}
            onPress={photographier}
            disabled={occupe}
          />
          <Pressable
            accessibilityLabel="Retourner la caméra"
            style={styles.rond}
            onPress={() => setFace(face === 'back' ? 'front' : 'back')}
          >
            <Feather name="refresh-cw" size={22} color={couleurs.blanc} />
          </Pressable>
        </View>
      </SafeAreaView>
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: '#000' },
  calque: { flex: 1, padding: 20, gap: 14 },
  rond: { width: 48, height: 48, borderRadius: 24, backgroundColor: 'rgba(0,0,0,0.45)', alignItems: 'center', justifyContent: 'center' },
  cadre: { flex: 1, marginHorizontal: 20, borderRadius: 24, borderWidth: 2, borderColor: 'rgba(255,255,255,0.6)' },
  bulle: { alignSelf: 'center', backgroundColor: 'rgba(0,0,0,0.6)', borderRadius: 30, paddingHorizontal: 16, paddingVertical: 8 },
  commandes: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  declencheur: { width: 76, height: 76, borderRadius: 38, backgroundColor: couleurs.blanc, borderWidth: 5, borderColor: 'rgba(255,255,255,0.5)' },
});
