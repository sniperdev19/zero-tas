import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { bilan, type Bilan } from '../../../src/api/agent';
import { Bouton, Texte } from '../../../src/components/ui';
import { telephoneAffiche } from '../../../src/format';
import { useSession } from '../../../src/store/session';
import { useTournee } from '../../../src/store/tournee';
import { couleurs } from '../../../src/theme';

export default function Profil() {
  const router = useRouter();
  const { utilisateur, deconnecter } = useSession();
  const { journee, enAttente } = useTournee();
  const [donnees, setDonnees] = useState<Bilan | null>(null);

  useFocusEffect(
    useCallback(() => {
      bilan().then(setDonnees).catch(() => {});
    }, []),
  );

  function sortir() {
    if (enAttente === 0) return void deconnecter();
    Alert.alert(
      'Des envois sont en attente',
      "Ils restent sur ce téléphone et partiront quand tu te reconnecteras avec ce compte.",
      [{ text: 'Annuler', style: 'cancel' }, { text: 'Se déconnecter', onPress: () => void deconnecter() }],
    );
  }

  const chiffre = (valeur: string, libelle: string) => (
    <View style={styles.chiffre}>
      <Texte poids="gras" taille={20}>{valeur}</Texte>
      <Texte couleur={couleurs.gris} taille={12}>{libelle}</Texte>
    </View>
  );

  return (
    <SafeAreaView style={styles.page} edges={['top']}>
      <ScrollView contentContainerStyle={{ padding: 16, gap: 10 }}>
        <Texte poids="gras" taille={22}>{utilisateur ? `${utilisateur.prenoms} ${utilisateur.nom}` : 'Mon profil'}</Texte>
        <Texte couleur={couleurs.gris}>
          Agent · {journee?.equipe?.nom ?? 'sans équipe'}
          {utilisateur ? ` · +225 ${telephoneAffiche(utilisateur.telephone)}` : ''}
        </Texte>
        <Texte poids="demi" style={{ marginTop: 10 }}>L'équipe ce mois-ci</Texte>
        <View style={styles.chiffres}>
          {chiffre(donnees ? String(donnees.ramasses) : '–', 'ramassés')}
          {chiffre(
            donnees?.delai_secondes != null ? `${(donnees.delai_secondes / 86400).toFixed(1).replace('.', ',')} j` : '–',
            'délai moyen',
          )}
          {chiffre(
            donnees && donnees.traitees > 0 ? `${Math.round((100 * donnees.ramasses) / donnees.traitees)} %` : '–',
            'étapes réussies',
          )}
        </View>
        <Bouton titre="Changer mon mot de passe" variante="contour" onPress={() => router.push('/mot-de-passe')} />
        <Bouton titre="Se déconnecter" variante="lien" onPress={sortir} />
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  chiffres: { flexDirection: 'row', gap: 8, marginBottom: 10 },
  chiffre: { flex: 1, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, padding: 12 },
});
