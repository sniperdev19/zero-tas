import { Feather } from '@expo/vector-icons';
import { Image } from 'expo-image';
import * as Location from 'expo-location';
import { Redirect, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../src/api/client';
import {
  confirmer,
  envoyerSignalement,
  referentiels,
  sourcePhoto,
  verifierDoublon,
  type Position,
  type Referentiels,
  type Taille,
  type Voisin,
} from '../../src/api/endpoints';
import { Badge, Bouton, Entete, Texte } from '../../src/components/ui';
import { ilYA } from '../../src/format';
import { lireBrouillon } from '../../src/store/brouillon';
import { couleurs, police } from '../../src/theme';

export default function Formulaire() {
  const router = useRouter();
  const [brouillon] = useState(lireBrouillon);
  const [position, setPosition] = useState<Position | null>(brouillon?.position ?? null);
  const [types, setTypes] = useState<Referentiels['types_dechets']>([]);
  const [typeId, setTypeId] = useState<number | null>(null);
  const [taille, setTaille] = useState<Taille>('moyen');
  const [repere, setRepere] = useState('');
  const [quartier, setQuartier] = useState<string | null>(null);
  const [doublon, setDoublon] = useState<Voisin | null>(null);
  const [occupe, setOccupe] = useState(false);
  const [erreur, setErreur] = useState('');

  useEffect(() => {
    referentiels().then((r) => setTypes(r.types_dechets)).catch((e) => setErreur(message(e)));
  }, []);

  // Photo prise avant la reponse du GPS : on cherche la position ici.
  useEffect(() => {
    if (position) return;
    (async () => {
      const { granted } = await Location.requestForegroundPermissionsAsync();
      if (!granted) return;
      const { coords } = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High });
      setPosition({ latitude: coords.latitude, longitude: coords.longitude, precision: coords.accuracy });
    })().catch(() => {});
  }, [position]);

  useEffect(() => {
    if (!position) return;
    verifierDoublon(position)
      .then((r) => {
        setQuartier(r.quartier?.nom ?? 'Hors zone couverte');
        setDoublon(r.doublons.find((d) => !d.est_le_mien && !d.deja_confirme) ?? null);
      })
      .catch((e) => setErreur(message(e)));
  }, [position]);

  if (!brouillon) return <Redirect href="/accueil" />;
  const { photo } = brouillon;

  async function envoyer() {
    if (!position || !typeId) return;
    setOccupe(true);
    setErreur('');
    try {
      const s = await envoyerSignalement({ photo, position, typeId, taille, repere });
      router.replace({
        pathname: '/envoye',
        params: { id: s.id, reference: s.reference, type: s.type, quartier: s.quartier ?? '' },
      });
    } catch (e) {
      setErreur(message(e));
    } finally {
      setOccupe(false);
    }
  }

  async function memeTas(id: number) {
    try {
      await confirmer(id);
      Alert.alert('Merci !', 'Ta confirmation fait remonter la priorité de ce tas.');
      router.dismissTo('/accueil');
    } catch (e) {
      Alert.alert('Impossible de confirmer', message(e));
    }
  }

  return (
    <SafeAreaView style={styles.page}>
      <Entete titre="Nouveau signalement" />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }} keyboardShouldPersistTaps="handled">
          <View>
            <Image source={{ uri: photo }} style={styles.photo} />
            <Pressable style={styles.reprendre} onPress={() => router.replace('/signaler')}>
              <Texte poids="gras" taille={12}>Reprendre</Texte>
            </Pressable>
          </View>

          <View style={styles.position}>
            <Feather name="map-pin" size={22} color={position ? couleurs.vert : couleurs.rouge} />
            <View style={{ flex: 1 }}>
              <Texte poids="gras">{position ? (quartier ?? 'Recherche du quartier…') : 'Recherche de la position…'}</Texte>
              <Texte couleur={couleurs.gris} taille={12}>
                {position
                  ? `${position.latitude.toFixed(5)}, ${position.longitude.toFixed(5)} · précision ± ${Math.round(position.precision ?? 0)} m`
                  : 'Reste près du tas et autorise la position.'}
              </Texte>
            </View>
          </View>

          <Texte poids="demi" couleur={couleurs.gris}>Type de déchets</Texte>
          <View style={styles.types}>
            {types.map((t) => (
              <Pressable key={t.id} onPress={() => setTypeId(t.id)} style={[styles.puce, typeId === t.id && styles.puceActive]}>
                <View style={[styles.pastille, { backgroundColor: t.couleur_hex }]} />
                <Texte poids={typeId === t.id ? 'gras' : 'normal'}>{t.libelle}</Texte>
              </Pressable>
            ))}
          </View>

          <Texte poids="demi" couleur={couleurs.gris}>Taille du tas</Texte>
          <View style={styles.tailles}>
            {(['petit', 'moyen', 'gros'] as const).map((t) => (
              <Pressable key={t} onPress={() => setTaille(t)} style={[styles.taille, taille === t && styles.tailleActive]}>
                <Texte poids="gras" couleur={taille === t ? couleurs.vertFonce : couleurs.gris}>
                  {t[0].toUpperCase() + t.slice(1)}
                </Texte>
              </Pressable>
            ))}
          </View>

          <Texte poids="demi" couleur={couleurs.gris}>Repère (facultatif)</Texte>
          <TextInput style={styles.champ} maxLength={150} placeholder="Derrière le marché…" value={repere} onChangeText={setRepere} />

          {!!erreur && <Texte couleur={couleurs.rouge}>{erreur}</Texte>}
          <Bouton titre="Envoyer le signalement" onPress={envoyer} occupe={occupe} desactive={!position || !typeId} />
        </ScrollView>
      </KeyboardAvoidingView>

      <Modal visible={!!doublon} transparent animationType="slide" onRequestClose={() => setDoublon(null)}>
        {doublon && (
          <View style={styles.voile}>
            <View style={styles.feuille}>
              <Texte poids="gras" taille={20}>Déjà signalé ?</Texte>
              <Texte couleur={couleurs.gris}>Un tas est signalé à {doublon.distance_m} m de toi</Texte>
              <View style={styles.position}>
                {doublon.a_photo && <Image source={sourcePhoto(doublon.id)} style={styles.vignette} />}
                <View style={{ flex: 1, gap: 4 }}>
                  <Texte poids="gras">{doublon.reference}</Texte>
                  <Texte couleur={couleurs.gris} taille={12}>{doublon.type} · {ilYA(doublon.cree_le)}</Texte>
                  <Badge statut={doublon.statut} />
                </View>
              </View>
              <Texte couleur={couleurs.vertFonce}>Si c'est le même tas, confirme qu'il est toujours là : il passera plus vite dans la tournée.</Texte>
              <Bouton titre="Oui, c'est le même : toujours là" onPress={() => memeTas(doublon.id)} />
              <Bouton titre="Non, c'est un autre tas" variante="contour" onPress={() => setDoublon(null)} />
            </View>
          </View>
        )}
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  photo: { height: 190, borderRadius: 16 },
  reprendre: { position: 'absolute', right: 12, bottom: 12, backgroundColor: couleurs.blanc, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 8 },
  position: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 14, padding: 12 },
  types: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  puce: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 30, paddingHorizontal: 14, paddingVertical: 9 },
  puceActive: { borderColor: couleurs.vert, backgroundColor: couleurs.vertPale },
  pastille: { width: 10, height: 10, borderRadius: 5 },
  tailles: { flexDirection: 'row', backgroundColor: couleurs.fond, borderRadius: 14, padding: 4 },
  taille: { flex: 1, alignItems: 'center', paddingVertical: 12, borderRadius: 11 },
  tailleActive: { backgroundColor: couleurs.blanc },
  champ: { height: 50, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, paddingHorizontal: 14, fontFamily: police.normal },
  voile: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.5)' },
  feuille: { backgroundColor: couleurs.blanc, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 22, gap: 12 },
  vignette: { width: 80, height: 80, borderRadius: 12 },
});
