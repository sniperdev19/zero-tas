import { Feather } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../../src/api/client';
import { detail, sourcePhoto, type Detail, type Statut } from '../../../src/api/endpoints';
import { Badge, Entete, Texte } from '../../../src/components/ui';
import { dateHeure, jour } from '../../../src/format';
import { couleurs } from '../../../src/theme';

type Etape = { titre: string; sous: string; faite: boolean };

/** Parcours du signalement, avec les etapes encore a venir. */
function etapes(s: Detail): Etape[] {
  const quand = (statut: Statut) => s.historique.find((h) => h.statut === statut)?.le;
  const etape = (titre: string, statut: Statut): Etape => {
    const le = quand(statut);
    return { titre, sous: le ? dateHeure(le) : 'en attente', faite: !!le };
  };
  const envoye = etape('Envoyé', 'en_attente');

  if (s.statut === 'rejete' || s.statut === 'doublon') {
    const titre = s.statut === 'rejete' ? 'Non retenu' : 'Déjà signalé — rattaché au signalement d’origine';
    return [envoye, { titre, sous: s.motif ?? '', faite: true }];
  }

  const prevu = s.tournee
    ? { titre: `Prévu dans la tournée de l'${s.tournee.equipe}`, sous: jour(s.tournee.date_prevue), faite: true }
    : etape('Prévu dans une tournée', 'assigne');
  const fin =
    s.statut === 'impossible'
      ? { titre: 'Ramassage reporté', sous: s.motif ?? '', faite: true }
      : etape('Ramassé', 'ramasse');

  return [envoye, etape('Validé par le service propreté', 'valide'), prevu, fin];
}

export default function Suivi() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [s, setS] = useState<Detail | null>(null);
  const [erreur, setErreur] = useState('');

  useFocusEffect(
    useCallback(() => {
      detail(Number(id)).then(setS).catch((e) => setErreur(message(e)));
    }, [id]),
  );

  return (
    <SafeAreaView style={styles.page}>
      <Entete titre={s?.reference} />
      {!s ? (
        <Texte couleur={couleurs.gris} style={{ padding: 24 }}>{erreur || 'Chargement…'}</Texte>
      ) : (
        <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }}>
          <Image source={sourcePhoto(s.id)} style={styles.photo} />
          <View style={styles.ligne}>
            <Texte poids="gras" taille={18} style={{ flex: 1 }}>{s.type}</Texte>
            <Badge statut={s.statut} />
          </View>
          <View style={styles.ligne}>
            <Feather name="map-pin" size={16} color={couleurs.gris} />
            <Texte couleur={couleurs.gris} style={{ flex: 1 }}>
              {[s.quartier ?? 'Hors zone', s.repere].filter(Boolean).join(' · ')}
            </Texte>
          </View>
          <View style={styles.bloc}>
            <Texte poids="gras" taille={15}>Suivi</Texte>
            {etapes(s).map((e) => (
              <View key={e.titre} style={styles.ligne}>
                <Feather name={e.faite ? 'check-circle' : 'circle'} size={22} color={e.faite ? couleurs.vert : couleurs.bord} />
                <View style={{ flex: 1 }}>
                  <Texte poids="demi" couleur={e.faite ? couleurs.encre : couleurs.gris}>{e.titre}</Texte>
                  <Texte couleur={couleurs.gris} taille={12}>{e.sous}</Texte>
                </View>
              </View>
            ))}
          </View>
          {s.nb_confirmations > 0 && (
            <View style={styles.voisins}>
              <Texte couleur={couleurs.vertFonce}>
                {s.nb_confirmations === 1 ? '1 voisin a confirmé' : `${s.nb_confirmations} voisins ont confirmé`} que le tas est toujours là.
              </Texte>
            </View>
          )}
        </ScrollView>
      )}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  photo: { height: 210, borderRadius: 16 },
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  bloc: { borderWidth: 1, borderColor: couleurs.bord, borderRadius: 16, padding: 16, gap: 16 },
  voisins: { backgroundColor: couleurs.vertPale, borderRadius: 14, padding: 14 },
});
