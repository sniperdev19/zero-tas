import { Feather } from '@expo/vector-icons';
import { Linking, Pressable, StyleSheet, View } from 'react-native';

import type { Etape } from '../api/agent';
import { useTournee } from '../store/tournee';
import { couleurs } from '../theme';
import { Texte } from './ui';

export const TAILLES = { petit: 'Petit', moyen: 'Moyen', gros: 'Gros' };

export const itineraire = ({ signalement: s }: Etape) =>
  Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${s.latitude},${s.longitude}`);

/** Envois en attente de reseau et envois refuses par le serveur. */
export function Envois() {
  const { enAttente, refus, oublierRefus, erreur } = useTournee();

  return (
    <>
      {enAttente > 0 && (
        <View style={[styles.bandeau, { backgroundColor: couleurs.orangePale }]}>
          <Feather name="upload-cloud" size={18} color={couleurs.orange} />
          <Texte style={{ flex: 1 }}>{enAttente} envoi(s) en attente de réseau. Ils partiront tout seuls.</Texte>
        </View>
      )}
      {enAttente === 0 && !!erreur && (
        <View style={[styles.bandeau, { backgroundColor: couleurs.orangePale }]}>
          <Feather name="wifi-off" size={18} color={couleurs.orange} />
          <Texte style={{ flex: 1 }}>{erreur}</Texte>
        </View>
      )}
      {refus.length > 0 && (
        <Pressable style={[styles.bandeau, { backgroundColor: '#FCE4EA' }]} onPress={oublierRefus}>
          <Feather name="alert-triangle" size={18} color={couleurs.rouge} />
          <View style={{ flex: 1 }}>
            {refus.map((r) => (
              <Texte key={r.cle} couleur={couleurs.rouge}>{r.texte}</Texte>
            ))}
            <Texte poids="demi" couleur={couleurs.rouge}>Toucher pour effacer</Texte>
          </View>
        </Pressable>
      )}
    </>
  );
}

const styles = StyleSheet.create({
  bandeau: { flexDirection: 'row', gap: 10, alignItems: 'center', borderRadius: 12, padding: 12, marginBottom: 10 },
});
