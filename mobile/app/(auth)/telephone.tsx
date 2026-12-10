import { Feather } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../src/api/client';
import { demanderCode } from '../../src/api/endpoints';
import { Bouton, Entete, Texte } from '../../src/components/ui';
import { telephoneAffiche } from '../../src/format';
import { couleurs, police } from '../../src/theme';

export default function Telephone() {
  const router = useRouter();
  const [numero, setNumero] = useState('');
  const [accepte, setAccepte] = useState(false);
  const [occupe, setOccupe] = useState(false);
  const [erreur, setErreur] = useState('');

  async function envoyer() {
    setOccupe(true);
    setErreur('');
    try {
      await demanderCode('+225' + numero);
      router.push({ pathname: '/code', params: { telephone: '+225' + numero } });
    } catch (e) {
      setErreur(message(e));
    } finally {
      setOccupe(false);
    }
  }

  return (
    <SafeAreaView style={styles.page}>
      <Entete />
      <KeyboardAvoidingView style={styles.corps} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <Texte poids="gras" taille={26}>Ton numéro de téléphone</Texte>
        <Texte couleur={couleurs.gris} style={{ marginVertical: 12 }}>
          On t'envoie un code par SMS pour te connecter. Pas de mot de passe à retenir.
        </Texte>
        <View style={styles.ligne}>
          <View style={styles.indicatif}>
            <Texte poids="gras" taille={17}>+225</Texte>
          </View>
          <TextInput
            accessibilityLabel="Numéro de téléphone"
            style={styles.champ}
            keyboardType="phone-pad"
            placeholder="07 00 00 00 00"
            autoFocus
            value={telephoneAffiche(numero)}
            onChangeText={(v) => setNumero(v.replace(/\D/g, '').slice(0, 10))}
          />
        </View>
        <Pressable
          accessibilityRole="checkbox"
          accessibilityState={{ checked: accepte }}
          style={styles.accord}
          onPress={() => setAccepte(!accepte)}
        >
          <View style={[styles.case, accepte && styles.caseCochee]}>
            {accepte && <Feather name="check" size={16} color={couleurs.blanc} />}
          </View>
          <Texte style={{ flex: 1 }}>
            J'accepte les conditions d'utilisation et la politique de confidentialité (données traitées selon la loi ivoirienne n° 2013-450).
          </Texte>
        </Pressable>
        <Pressable onPress={() => router.push('/confidentialite')}>
          <Texte poids="demi" couleur={couleurs.vert} style={{ marginTop: 10 }}>Lire la politique de confidentialité</Texte>
        </Pressable>
        <View style={{ flex: 1 }} />
        {!!erreur && <Texte couleur={couleurs.rouge} style={{ marginBottom: 10 }}>{erreur}</Texte>}
        <Bouton titre="Recevoir le code" onPress={envoyer} occupe={occupe} desactive={numero.length !== 10 || !accepte} />
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  corps: { flex: 1, padding: 24 },
  ligne: { flexDirection: 'row', gap: 10, marginTop: 10 },
  indicatif: { borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, paddingHorizontal: 16, justifyContent: 'center' },
  champ: { flex: 1, height: 56, borderWidth: 2, borderColor: couleurs.vert, borderRadius: 12, paddingHorizontal: 16, fontSize: 18, fontFamily: police.demi },
  accord: { flexDirection: 'row', gap: 12, marginTop: 20 },
  case: { width: 24, height: 24, borderRadius: 6, borderWidth: 2, borderColor: couleurs.bord, alignItems: 'center', justifyContent: 'center' },
  caseCochee: { backgroundColor: couleurs.vert, borderColor: couleurs.vert },
});
