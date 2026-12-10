import { Feather } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import type { ReactNode } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View, type TextProps, type TextStyle } from 'react-native';

import type { Statut } from '../api/endpoints';
import { couleurs, police } from '../theme';

type Poids = keyof typeof police;

export function Texte({
  poids = 'normal',
  taille = 14,
  couleur = couleurs.encre,
  style,
  ...props
}: TextProps & { poids?: Poids; taille?: number; couleur?: string; style?: TextStyle | TextStyle[] }) {
  return <Text {...props} style={[{ fontFamily: police[poids], fontSize: taille, color: couleur }, style]} />;
}

export function Bouton({
  titre,
  onPress,
  variante = 'plein',
  occupe = false,
  desactive = false,
}: {
  titre: string;
  onPress: () => void;
  variante?: 'plein' | 'contour' | 'lien';
  occupe?: boolean;
  desactive?: boolean;
}) {
  const clair = variante !== 'plein';
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      disabled={occupe || desactive}
      style={[styles.bouton, styles[variante], (occupe || desactive) && { opacity: 0.5 }]}
    >
      {occupe ? (
        <ActivityIndicator color={clair ? couleurs.vert : couleurs.blanc} />
      ) : (
        <Texte poids="gras" taille={15} couleur={variante === 'plein' ? couleurs.blanc : variante === 'lien' ? couleurs.vert : couleurs.encre}>
          {titre}
        </Texte>
      )}
    </Pressable>
  );
}

export function Entete({ titre, action }: { titre?: string; action?: ReactNode }) {
  const router = useRouter();
  return (
    <View style={styles.entete}>
      <Pressable accessibilityLabel="Retour" onPress={() => router.back()} style={styles.retour}>
        <Feather name="chevron-left" size={22} color={couleurs.encre} />
      </Pressable>
      <Texte poids="gras" taille={18} style={{ flex: 1 }}>
        {titre}
      </Texte>
      {action}
    </View>
  );
}

const STATUTS: Record<Statut, [string, string, string]> = {
  en_attente: ['En attente', couleurs.orange, couleurs.orangePale],
  valide: ['Validé', '#2563EB', '#E4ECFD'],
  assigne: ['Assigné', '#7C3AED', '#EFE7FD'],
  ramasse: ['Ramassé', couleurs.vert, couleurs.vertPale],
  rejete: ['Rejeté', couleurs.rouge, '#FCE4EA'],
  doublon: ['Doublon', couleurs.gris, couleurs.fond],
  impossible: ['Reporté', '#B45309', '#FEF3C7'],
};

export function Badge({ statut }: { statut: Statut }) {
  const [libelle, couleur, fond] = STATUTS[statut];
  return (
    <View style={[styles.badge, { backgroundColor: fond }]}>
      <Texte poids="demi" taille={12} couleur={couleur}>
        ● {libelle}
      </Texte>
    </View>
  );
}

const styles = StyleSheet.create({
  bouton: { height: 54, borderRadius: 14, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 16 },
  plein: { backgroundColor: couleurs.vert },
  contour: { borderWidth: 1, borderColor: couleurs.bord, backgroundColor: couleurs.blanc },
  lien: {},
  entete: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 16, paddingVertical: 10 },
  retour: { width: 40, height: 40, borderRadius: 12, backgroundColor: couleurs.fond, alignItems: 'center', justifyContent: 'center' },
  badge: { alignSelf: 'flex-start', borderRadius: 20, paddingHorizontal: 10, paddingVertical: 3 },
});
