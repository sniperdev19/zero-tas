import { Image } from 'expo-image';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { FlatList, Pressable, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../../src/api/client';
import { mesSignalements, sourcePhoto, type Signalement, type Totaux } from '../../../src/api/endpoints';
import { Badge, Texte } from '../../../src/components/ui';
import { ilYA } from '../../../src/format';
import { couleurs } from '../../../src/theme';

const FILTRES = { tous: 'Tous', cours: 'En cours', ramasses: 'Ramassés' } as const;
const EN_COURS = ['en_attente', 'valide', 'assigne', 'impossible'];

export default function MesSignalements() {
  const router = useRouter();
  const [liste, setListe] = useState<Signalement[]>([]);
  const [totaux, setTotaux] = useState<Totaux | null>(null);
  const [page, setPage] = useState({ page: 1, pages: 1 });
  const [filtre, setFiltre] = useState<keyof typeof FILTRES>('tous');
  const [erreur, setErreur] = useState('');

  const charger = useCallback(async (numero: number) => {
    try {
      const r = await mesSignalements(numero);
      setListe((avant) => (numero === 1 ? r.signalements : [...avant, ...r.signalements]));
      setTotaux(r.totaux);
      setPage({ page: r.page, pages: r.pages });
      setErreur('');
    } catch (e) {
      setErreur(message(e));
    }
  }, []);

  useFocusEffect(useCallback(() => void charger(1), [charger]));

  const nombres = { tous: totaux?.total, cours: totaux?.en_cours, ramasses: totaux?.ramasses };
  const visibles = liste.filter(
    (s) => filtre === 'tous' || (filtre === 'cours' ? EN_COURS.includes(s.statut) : s.statut === 'ramasse'),
  );

  return (
    <SafeAreaView style={styles.page} edges={['top']}>
      <Texte poids="gras" taille={20} style={{ padding: 20, paddingBottom: 12 }}>Mes signalements</Texte>
      <View style={styles.filtres}>
        {(Object.keys(FILTRES) as (keyof typeof FILTRES)[]).map((f) => (
          <Pressable key={f} onPress={() => setFiltre(f)} style={[styles.filtre, filtre === f && styles.actif]}>
            <Texte poids="demi">{FILTRES[f]} {nombres[f] ?? ''}</Texte>
          </Pressable>
        ))}
      </View>
      <FlatList
        data={visibles}
        keyExtractor={(s) => String(s.id)}
        contentContainerStyle={{ padding: 20, gap: 12 }}
        onEndReached={() => page.page < page.pages && charger(page.page + 1)}
        ListEmptyComponent={<Texte couleur={couleurs.gris}>{erreur || 'Aucun signalement pour le moment.'}</Texte>}
        renderItem={({ item }) => (
          <Pressable style={styles.carte} onPress={() => router.push({ pathname: '/signalement/[id]', params: { id: item.id } })}>
            <Image source={sourcePhoto(item.id)} style={styles.vignette} />
            <View style={{ flex: 1, gap: 4 }}>
              <Texte poids="gras">{item.reference}</Texte>
              <Texte couleur={couleurs.gris} taille={12}>{[item.type, item.quartier].filter(Boolean).join(' · ')}</Texte>
              <Texte couleur={couleurs.gris} taille={11}>{ilYA(item.cree_le)}</Texte>
              <Badge statut={item.statut} />
            </View>
          </Pressable>
        )}
      />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.fond },
  filtres: { flexDirection: 'row', gap: 8, paddingHorizontal: 20 },
  filtre: { borderWidth: 1, borderColor: couleurs.bord, backgroundColor: couleurs.blanc, borderRadius: 30, paddingHorizontal: 14, paddingVertical: 8 },
  actif: { borderColor: couleurs.vert, backgroundColor: couleurs.vertPale },
  carte: { flexDirection: 'row', gap: 12, backgroundColor: couleurs.blanc, borderRadius: 16, borderWidth: 1, borderColor: couleurs.bord, padding: 12 },
  vignette: { width: 76, height: 76, borderRadius: 12 },
});
