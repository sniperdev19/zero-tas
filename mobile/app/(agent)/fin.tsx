import { useRouter } from 'expo-router';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Envois } from '../../src/components/agent';
import { Bouton, Texte } from '../../src/components/ui';
import { dateHeure } from '../../src/format';
import { useTournee } from '../../src/store/tournee';
import { couleurs } from '../../src/theme';

export default function Fin() {
  const router = useRouter();
  const { journee } = useTournee();
  const tournee = journee?.tournee;
  const compter = (statut: string) => tournee?.etapes.filter((e) => e.statut === statut).length ?? 0;
  const minutes =
    tournee?.demarree_le && tournee.terminee_le
      ? Math.round((Date.parse(tournee.terminee_le) - Date.parse(tournee.demarree_le)) / 60000)
      : null;

  const ligne = (libelle: string, valeur: string) => (
    <View style={styles.ligne}>
      <Texte couleur={couleurs.gris}>{libelle}</Texte>
      <Texte poids="demi">{valeur}</Texte>
    </View>
  );

  return (
    <SafeAreaView style={styles.page}>
      <ScrollView contentContainerStyle={{ padding: 24 }}>
        <Texte poids="gras" taille={26} style={{ marginBottom: 14 }}>Tournée terminée</Texte>
        <Envois />
        {tournee && (
          <>
            {ligne('Ramassés', String(compter('fait')))}
            {ligne('Impossibles', String(compter('impossible')))}
            {ligne('Non traités', String(compter('a_faire')))}
            {ligne('Distance prévue', `${String(tournee.distance_km).replace('.', ',')} km`)}
            {minutes !== null && ligne('Durée', `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')}`)}
            {tournee.demarree_le && ligne('Début', dateHeure(tournee.demarree_le))}
            {tournee.terminee_le && ligne('Fin', dateHeure(tournee.terminee_le))}
          </>
        )}
        <View style={{ marginTop: 24 }}>
          <Bouton titre="Retour à l'accueil" onPress={() => router.dismissTo('/tournee')} />
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  ligne: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 12, borderTopWidth: 1, borderColor: couleurs.bord },
});
