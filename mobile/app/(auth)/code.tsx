import { useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { message } from '../../src/api/client';
import { demanderCode, verifierCode } from '../../src/api/endpoints';
import { Bouton, Entete, Texte } from '../../src/components/ui';
import { telephoneAffiche } from '../../src/format';
import { useSession } from '../../src/store/session';
import { couleurs, police } from '../../src/theme';

const ATTENTE = 60;

export default function Code() {
  const { telephone } = useLocalSearchParams<{ telephone: string }>();
  const { connecter } = useSession();
  const [code, setCode] = useState('');
  const [reste, setReste] = useState(ATTENTE);
  const [occupe, setOccupe] = useState(false);
  const [erreur, setErreur] = useState('');

  useEffect(() => {
    const minuteur = setInterval(() => setReste((r) => Math.max(0, r - 1)), 1000);
    return () => clearInterval(minuteur);
  }, []);

  async function valider(saisie: string) {
    setOccupe(true);
    setErreur('');
    try {
      const session = await verifierCode(telephone, saisie);
      await connecter(session.jeton, session.utilisateur);
    } catch (e) {
      setErreur(message(e));
      setCode('');
    } finally {
      setOccupe(false);
    }
  }

  async function renvoyer() {
    setErreur('');
    try {
      await demanderCode(telephone);
      setReste(ATTENTE);
    } catch (e) {
      setErreur(message(e));
    }
  }

  return (
    <SafeAreaView style={styles.page}>
      <Entete />
      <View style={styles.corps}>
        <Texte poids="gras" taille={26}>Entre le code</Texte>
        <Texte couleur={couleurs.gris} style={{ marginVertical: 12 }}>
          Envoyé par SMS au <Texte poids="gras">{telephoneAffiche(telephone ?? '')}</Texte>
        </Texte>
        <TextInput
          accessibilityLabel="Code à 6 chiffres"
          style={styles.champ}
          keyboardType="number-pad"
          autoComplete="sms-otp"
          textContentType="oneTimeCode"
          autoFocus
          maxLength={6}
          value={code}
          onChangeText={(v) => {
            const chiffres = v.replace(/\D/g, '');
            setCode(chiffres);
            if (chiffres.length === 6) void valider(chiffres);
          }}
        />
        {!!erreur && <Texte couleur={couleurs.rouge} style={{ marginTop: 10 }}>{erreur}</Texte>}
        <Pressable disabled={reste > 0} onPress={renvoyer} style={{ marginVertical: 18 }}>
          <Texte poids="demi" couleur={couleurs.vert} style={{ textAlign: 'center' }}>
            {reste > 0 ? `Renvoyer le code dans 0:${String(reste).padStart(2, '0')}` : 'Renvoyer le code'}
          </Texte>
        </Pressable>
        <Bouton titre="Se connecter" onPress={() => valider(code)} occupe={occupe} desactive={code.length !== 6} />
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  corps: { padding: 24 },
  champ: { height: 64, borderWidth: 2, borderColor: couleurs.vert, borderRadius: 14, textAlign: 'center', fontSize: 28, letterSpacing: 12, fontFamily: police.gras },
});
