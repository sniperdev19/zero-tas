import { Feather } from '@expo/vector-icons';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { connexionAgent } from '../../src/api/agent';
import { message } from '../../src/api/client';
import { Bouton, Entete, Texte } from '../../src/components/ui';
import { telephoneAffiche } from '../../src/format';
import { useSession } from '../../src/store/session';
import { couleurs, police } from '../../src/theme';

export default function ConnexionAgent() {
  const { connecter } = useSession();
  const [numero, setNumero] = useState('');
  const [secret, setSecret] = useState('');
  const [visible, setVisible] = useState(false);
  const [occupe, setOccupe] = useState(false);
  const [erreur, setErreur] = useState('');

  async function entrer() {
    setOccupe(true);
    setErreur('');
    try {
      const session = await connexionAgent('+225' + numero, secret);
      await connecter(session.jeton, session.utilisateur);
    } catch (e) {
      setErreur(message(e));
      setOccupe(false);
    }
  }

  return (
    <SafeAreaView style={styles.page}>
      <Entete />
      <KeyboardAvoidingView style={styles.corps} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <Texte poids="gras" taille={26}>Espace agent</Texte>
        <Texte couleur={couleurs.gris} style={{ marginVertical: 12 }}>
          Compte créé par le service propreté.
        </Texte>
        <TextInput
          accessibilityLabel="Numéro de téléphone"
          style={styles.champ}
          keyboardType="phone-pad"
          placeholder="07 00 00 00 00"
          value={telephoneAffiche(numero)}
          onChangeText={(v) => setNumero(v.replace(/\D/g, '').slice(0, 10))}
        />
        <View style={styles.secret}>
          <TextInput
            accessibilityLabel="Mot de passe"
            style={[styles.champ, { flex: 1 }]}
            placeholder="Mot de passe"
            secureTextEntry={!visible}
            autoCapitalize="none"
            value={secret}
            onChangeText={setSecret}
          />
          <Pressable accessibilityLabel="Afficher le mot de passe" onPress={() => setVisible(!visible)} style={styles.oeil}>
            <Feather name={visible ? 'eye-off' : 'eye'} size={20} color={couleurs.gris} />
          </Pressable>
        </View>
        <Texte couleur={couleurs.gris} style={{ marginTop: 12 }}>Mot de passe oublié ? Contacte ton superviseur.</Texte>
        <View style={{ flex: 1 }} />
        {!!erreur && <Texte couleur={couleurs.rouge} style={{ marginBottom: 10 }}>{erreur}</Texte>}
        <Bouton titre="Se connecter" onPress={entrer} occupe={occupe} desactive={numero.length !== 10 || secret === ''} />
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  corps: { flex: 1, padding: 24 },
  champ: { height: 56, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, paddingHorizontal: 16, fontSize: 16, fontFamily: police.demi, marginTop: 10 },
  secret: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  oeil: { width: 48, height: 56, marginTop: 10, alignItems: 'center', justifyContent: 'center' },
});
