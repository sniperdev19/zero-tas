import { Feather } from '@expo/vector-icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Bouton, Entete, Texte } from '../../../src/components/ui';
import { useTournee } from '../../../src/store/tournee';
import { couleurs, police } from '../../../src/theme';

const AUTRE = 'Autre motif';
const MOTIFS = [
  'Accès bloqué (véhicule, travaux)',
  'Tas trop gros pour le véhicule',
  'Déchets dangereux : besoin d’une équipe spéciale',
  'Tas introuvable à cette position',
  AUTRE,
];

export default function Impossible() {
  const router = useRouter();
  const { id } = useLocalSearchParams<{ id: string }>();
  const { journee, ajouter } = useTournee();
  const [choix, setChoix] = useState('');
  const [autre, setAutre] = useState('');
  const etape = journee?.tournee?.etapes.find((e) => e.id === Number(id));
  const motif = choix === AUTRE ? autre.trim() : choix;

  async function confirmer() {
    if (!etape || !motif) return;
    await ajouter({ type: 'impossible', etapeId: etape.id, motif, reference: etape.signalement.reference });
    router.dismissTo('/tournee');
  }

  return (
    <SafeAreaView style={styles.page}>
      <Entete titre="Ramassage impossible" />
      <ScrollView contentContainerStyle={{ padding: 16, gap: 8 }} keyboardShouldPersistTaps="handled">
        {MOTIFS.map((m) => (
          <Pressable
            key={m}
            accessibilityRole="radio"
            accessibilityState={{ checked: choix === m }}
            style={[styles.choix, choix === m && styles.actif]}
            onPress={() => setChoix(m)}
          >
            <Feather name={choix === m ? 'check-circle' : 'circle'} size={20} color={choix === m ? couleurs.vert : couleurs.gris} />
            <Texte style={{ flex: 1 }}>{m}</Texte>
          </Pressable>
        ))}
        {choix === AUTRE && (
          <TextInput
            accessibilityLabel="Précise le motif"
            placeholder="Précise le motif"
            style={styles.champ}
            maxLength={255}
            value={autre}
            onChangeText={setAutre}
          />
        )}
        <Texte couleur={couleurs.gris} style={{ marginVertical: 8 }}>
          Le signalement reviendra au superviseur pour être replanifié.
        </Texte>
        <View>
          <Bouton titre="Confirmer : impossible" onPress={confirmer} desactive={!motif || !etape} />
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  choix: { flexDirection: 'row', gap: 12, alignItems: 'center', borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, padding: 14 },
  actif: { borderColor: couleurs.vert, backgroundColor: couleurs.vertPale },
  champ: { height: 52, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, paddingHorizontal: 14, fontFamily: police.normal },
});
