import { Redirect, useRouter } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { changerMotDePasse } from '../src/api/agent';
import { definirJeton, message } from '../src/api/client';
import { moi } from '../src/api/endpoints';
import { Bouton, Entete, Texte } from '../src/components/ui';
import { useSession } from '../src/store/session';
import { couleurs, police } from '../src/theme';

/** Changement du mot de passe agent, obligatoire quand il a ete fixe par le superviseur. */
export default function MotDePasse() {
  const router = useRouter();
  const { connecte, utilisateur, connecter, deconnecter } = useSession();
  const [actuel, setActuel] = useState('');
  const [nouveau, setNouveau] = useState('');
  const [encore, setEncore] = useState('');
  const [occupe, setOccupe] = useState(false);
  const [erreur, setErreur] = useState('');
  const impose = utilisateur?.changement_requis === true;

  if (!connecte) return <Redirect href="/bienvenue" />;

  async function valider() {
    if (nouveau !== encore) return setErreur('Les deux mots de passe ne sont pas identiques.');
    setOccupe(true);
    setErreur('');
    try {
      const { jeton } = await changerMotDePasse(actuel, nouveau);
      // L'ancien jeton est revoque : le nouveau doit etre en place avant tout autre appel.
      definirJeton(jeton);
      await connecter(jeton, await moi());
      router.replace('/tournee');
    } catch (e) {
      setErreur(message(e));
      setOccupe(false);
    }
  }

  const champ = (libelle: string, valeur: string, changer: (v: string) => void) => (
    <TextInput
      accessibilityLabel={libelle}
      placeholder={libelle}
      style={styles.champ}
      secureTextEntry
      autoCapitalize="none"
      value={valeur}
      onChangeText={changer}
    />
  );

  return (
    <SafeAreaView style={styles.page}>
      {!impose && <Entete />}
      <View style={styles.corps}>
        <Texte poids="gras" taille={24}>{impose ? 'Choisis ton mot de passe' : 'Changer mon mot de passe'}</Texte>
        <Texte couleur={couleurs.gris} style={{ marginVertical: 12 }}>10 caractères au minimum.</Texte>
        {champ('Mot de passe actuel', actuel, setActuel)}
        {champ('Nouveau mot de passe', nouveau, setNouveau)}
        {champ('Nouveau mot de passe, encore', encore, setEncore)}
        <View style={{ flex: 1 }} />
        {!!erreur && <Texte couleur={couleurs.rouge} style={{ marginBottom: 10 }}>{erreur}</Texte>}
        <Bouton titre="Enregistrer" onPress={valider} occupe={occupe} desactive={!actuel || nouveau.length < 10 || !encore} />
        {impose && <Bouton titre="Se déconnecter" variante="lien" onPress={() => void deconnecter()} />}
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: couleurs.blanc },
  corps: { flex: 1, padding: 24 },
  champ: { height: 56, borderWidth: 1, borderColor: couleurs.bord, borderRadius: 12, paddingHorizontal: 16, fontSize: 16, fontFamily: police.demi, marginTop: 10 },
});
