import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { bilan, type Bilan } from '../../../src/api/agent';
import { message } from '../../../src/api/client';
import { Texte } from '../../../src/components/ui';
import { jour } from '../../../src/format';
import { couleurs } from '../../../src/theme';

export default function Historique() {
  const [donnees, setDonnees] = useState<Bilan | null>(null);
  const [erreur, setErreur] = useState('');

  useFocusEffect(
    useCallback(() => {
      bilan()
        .then((b) => {
          setDonnees(b);
          setErreur('');
        })
        .catch((e) => setErreur(message(e)));
    }, []),
  );

  return (
    <SafeAreaView style={styles.page} edges={['top']}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Texte poids="gras" taille={20} style={{ marginBottom: 10 }}>Dernières tournées de l'équipe</Texte>
        {!!erreur && <Texte couleur={couleurs.rouge}>{erreur}</Texte>}
        {donnees?.tournees.length === 0 && <Texte couleur={couleurs.gris}>Aucune tournée terminée pour l'instant.</Texte>}
        {donnees?.tournees.map((t) => (
          <View key={t.reference} style={styles.ligne}>
            <Texte poids="demi">{t.reference} · {jour(t.date)}</Texte>
            <Texte couleur={couleurs.gris}>{t.etapes} étape(s) · {String(t.distance_km).replace('.', ',')} km estimés</Texte>
          </View>
        ))}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  ligne: { paddingVertical: 12, borderTopWidth: 1, borderColor: couleurs.bord },
});
