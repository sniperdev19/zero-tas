import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { FlatList, Pressable } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../src/api/client';
import { lireNotification, notifications, toutLire, type Notification } from '../../src/api/endpoints';
import { Entete, Texte } from '../../src/components/ui';
import { ilYA } from '../../src/format';
import { couleurs } from '../../src/theme';

export default function Notifications() {
  const router = useRouter();
  const [liste, setListe] = useState<Notification[]>([]);
  const [erreur, setErreur] = useState('');

  const charger = useCallback(() => {
    notifications().then(setListe).catch((e) => setErreur(message(e)));
  }, []);
  useFocusEffect(charger);

  async function ouvrir(n: Notification) {
    if (!n.lu) await lireNotification(n.id).catch(() => {});
    if (n.signalement_id) router.push({ pathname: '/signalement/[id]', params: { id: n.signalement_id } });
    else charger();
  }

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: couleurs.blanc }}>
      <Entete
        titre="Notifications"
        action={
          <Pressable onPress={() => toutLire().then(charger).catch((e) => setErreur(message(e)))}>
            <Texte poids="gras" couleur={couleurs.vert}>Tout lire</Texte>
          </Pressable>
        }
      />
      <FlatList
        data={liste}
        keyExtractor={(n) => String(n.id)}
        ListEmptyComponent={<Texte couleur={couleurs.gris} style={{ padding: 24 }}>{erreur || 'Rien de nouveau.'}</Texte>}
        renderItem={({ item }) => (
          <Pressable onPress={() => ouvrir(item)} style={{ padding: 18, backgroundColor: item.lu ? couleurs.blanc : couleurs.vertPale }}>
            <Texte poids="gras">{item.titre}</Texte>
            <Texte couleur={couleurs.gris}>{item.message}</Texte>
            <Texte couleur={couleurs.gris} taille={11}>{ilYA(item.cree_le)}</Texte>
          </Pressable>
        )}
      />
    </SafeAreaView>
  );
}
