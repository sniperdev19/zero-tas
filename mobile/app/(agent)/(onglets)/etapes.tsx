import { useRouter } from 'expo-router';
import { Alert, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Envois } from '../../../src/components/agent';
import { Bouton, Texte } from '../../../src/components/ui';
import { useTournee } from '../../../src/store/tournee';
import { couleurs } from '../../../src/theme';

export default function Etapes() {
  const router = useRouter();
  const { journee, ajouter } = useTournee();
  const tournee = journee?.tournee ?? null;
  const suivante = tournee?.statut === 'en_cours' ? tournee.etapes.find((e) => e.statut === 'a_faire') : undefined;
  const restantes = tournee?.etapes.filter((e) => e.statut === 'a_faire').length ?? 0;

  function terminer() {
    if (!tournee) return;
    const valider = async () => {
      await ajouter({ type: 'terminer', tourneeId: tournee.id });
      router.push('/fin');
    };
    Alert.alert(
      'Terminer la tournée ?',
      restantes > 0
        ? `${restantes} étape(s) non traitée(s) : le superviseur devra les replanifier.`
        : 'Toutes les étapes sont traitées.',
      [{ text: 'Pas encore', style: 'cancel' }, { text: 'Terminer', onPress: () => void valider() }],
    );
  }

  return (
    <SafeAreaView style={styles.page} edges={['top']}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Texte poids="gras" taille={20} style={{ marginBottom: 10 }}>Étapes</Texte>
        <Envois />
        {!tournee && <Texte couleur={couleurs.gris}>Aucune tournée aujourd'hui.</Texte>}
        {tournee?.etapes.map((e) => {
          const [libelle, couleur] =
            e.statut === 'fait'
              ? ['Fait', couleurs.vert]
              : e.statut === 'impossible'
                ? [`Impossible : ${e.motif}`, '#B45309']
                : e.id === suivante?.id
                  ? ['Suivante', '#2563EB']
                  : ['À faire', couleurs.gris];
          return (
            <Pressable key={e.id} style={styles.ligne} onPress={() => router.push(`/etape/${e.id}`)}>
              <View style={[styles.rang, { backgroundColor: couleur }]}>
                <Texte poids="gras" couleur={couleurs.blanc}>{e.ordre}</Texte>
              </View>
              <View style={{ flex: 1 }}>
                <Texte poids="demi">{e.signalement.quartier ?? 'Hors zone'} · {e.signalement.type}</Texte>
                <Texte couleur={couleurs.gris} taille={12}>{e.signalement.reference}</Texte>
                <Texte couleur={couleur} taille={12}>{libelle}</Texte>
              </View>
            </Pressable>
          );
        })}
        {tournee?.statut === 'en_cours' && (
          <View style={{ marginTop: 16 }}>
            <Bouton
              titre={restantes > 0 ? `Terminer la tournée (${restantes} restante(s))` : 'Terminer la tournée'}
              variante={restantes > 0 ? 'contour' : 'plein'}
              onPress={terminer}
            />
          </View>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  ligne: { flexDirection: 'row', gap: 12, paddingVertical: 12, borderTopWidth: 1, borderColor: couleurs.bord },
  rang: { width: 30, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center' },
});
