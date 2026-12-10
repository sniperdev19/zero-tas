import { Feather } from '@expo/vector-icons';
import Constants from 'expo-constants';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, Modal, Pressable, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../../src/api/client';
import { modifierProfil, referentiels, type Referentiels } from '../../../src/api/endpoints';
import { Bouton, Texte } from '../../../src/components/ui';
import { telephoneAffiche } from '../../../src/format';
import { useSession } from '../../../src/store/session';
import { couleurs, police } from '../../../src/theme';

export default function Profil() {
  const router = useRouter();
  const { utilisateur, rafraichir, deconnecter } = useSession();
  const [quartiers, setQuartiers] = useState<Referentiels['quartiers']>([]);
  const [fenetre, setFenetre] = useState<'nom' | 'quartier' | null>(null);
  const [nom, setNom] = useState('');
  const [prenoms, setPrenoms] = useState('');

  useFocusEffect(
    useCallback(() => {
      rafraichir().catch(() => {});
      referentiels().then((r) => setQuartiers(r.quartiers)).catch(() => {});
    }, [rafraichir]),
  );

  async function enregistrer(champs: Parameters<typeof modifierProfil>[0]) {
    try {
      await modifierProfil(champs);
      await rafraichir();
      setFenetre(null);
    } catch (e) {
      Alert.alert('Modification impossible', message(e));
    }
  }

  if (!utilisateur) return <SafeAreaView />;

  const initiales = (utilisateur.nom.charAt(0) + utilisateur.prenoms.charAt(0)).toUpperCase() || '?';
  const lignes: [keyof typeof Feather.glyphMap, string, string, () => void][] = [
    ['map-pin', 'Mon quartier', quartiers.find((q) => q.id === utilisateur.quartier_id)?.nom ?? 'À choisir', () => setFenetre('quartier')],
    ['bell', 'Notifications', '', () => router.push('/notifications')],
    ['shield', 'Confidentialité et données', '', () => router.push('/confidentialite')],
    ['file-text', "Conditions d'utilisation", '', () => router.push('/confidentialite')],
    ['log-out', 'Se déconnecter', '', () => void deconnecter()],
  ];

  return (
    <SafeAreaView style={styles.page} edges={['top']}>
      <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }}>
        <Texte poids="gras" taille={20}>Profil</Texte>
        <Pressable
          style={styles.identite}
          onPress={() => {
            setNom(utilisateur.nom);
            setPrenoms(utilisateur.prenoms);
            setFenetre('nom');
          }}
        >
          <View style={styles.avatar}>
            <Texte poids="gras" taille={20} couleur={couleurs.blanc}>{initiales}</Texte>
          </View>
          <View style={{ flex: 1 }}>
            <Texte poids="gras" taille={16}>{`${utilisateur.nom} ${utilisateur.prenoms}`.trim() || 'Ajoute ton nom'}</Texte>
            <Texte couleur={couleurs.gris}>{telephoneAffiche(utilisateur.telephone)}</Texte>
          </View>
          <Feather name="edit-2" size={18} color={couleurs.gris} />
        </Pressable>
        <View style={{ flexDirection: 'row', gap: 10 }}>
          {([['signalements', utilisateur.totaux.total, couleurs.encre], ['ramassés', utilisateur.totaux.ramasses, couleurs.vert], ['confirmations', utilisateur.totaux.confirmations, couleurs.orange]] as const).map(
            ([libelle, valeur, couleur]) => (
              <View key={libelle} style={styles.chiffre}>
                <Texte poids="gras" taille={20} couleur={couleur}>{valeur}</Texte>
                <Texte couleur={couleurs.gris} taille={11}>{libelle}</Texte>
              </View>
            ),
          )}
        </View>
        {lignes.map(([icone, libelle, valeur, action]) => (
          <Pressable key={libelle} style={styles.ligne} onPress={action}>
            <Feather name={icone} size={20} color={couleurs.encre} />
            <Texte taille={15} style={{ flex: 1 }}>{libelle}</Texte>
            <Texte couleur={couleurs.gris}>{valeur}</Texte>
          </Pressable>
        ))}
        <Texte couleur={couleurs.gris} taille={12} style={{ textAlign: 'center', marginTop: 16 }}>
          Zéro Tas · version {Constants.expoConfig?.version}
        </Texte>
      </ScrollView>

      <Modal visible={fenetre !== null} transparent animationType="slide" onRequestClose={() => setFenetre(null)}>
        <View style={styles.voile}>
          <View style={styles.feuille}>
            {fenetre === 'nom' ? (
              <>
                <TextInput style={styles.champ} placeholder="Nom" maxLength={80} value={nom} onChangeText={setNom} />
                <TextInput style={styles.champ} placeholder="Prénoms" maxLength={120} value={prenoms} onChangeText={setPrenoms} />
                <Bouton titre="Enregistrer" onPress={() => enregistrer({ nom, prenoms })} />
              </>
            ) : (
              <ScrollView style={{ maxHeight: 320 }}>
                {quartiers.map((q) => (
                  <Pressable key={q.id} style={styles.ligne} onPress={() => enregistrer({ quartier_id: q.id })}>
                    <Texte taille={15}>{q.nom}</Texte>
                  </Pressable>
                ))}
              </ScrollView>
            )}
            <Bouton titre="Annuler" variante="lien" onPress={() => setFenetre(null)} />
          </View>
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  identite: { flexDirection: 'row', alignItems: 'center', gap: 14, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 16, padding: 16 },
  avatar: { width: 58, height: 58, borderRadius: 29, backgroundColor: couleurs.vert, alignItems: 'center', justifyContent: 'center' },
  chiffre: { flex: 1, alignItems: 'center', borderWidth: 1, borderColor: couleurs.bord, borderRadius: 14, padding: 12 },
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 14, paddingVertical: 16, borderBottomWidth: 1, borderColor: couleurs.bord },
  voile: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.5)' },
  feuille: { backgroundColor: couleurs.blanc, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 22, gap: 12 },
  champ: { height: 50, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, paddingHorizontal: 14, fontFamily: police.normal },
});
