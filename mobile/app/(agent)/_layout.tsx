import { Redirect, Stack } from 'expo-router';

import { useSession } from '../../src/store/session';
import { FournisseurTournee } from '../../src/store/tournee';

export default function Agent() {
  const { pret, connecte, compte, utilisateur } = useSession();
  if (!pret) return null;
  if (!connecte) return <Redirect href="/bienvenue" />;
  if (compte?.role !== 'agent') return <Redirect href="/accueil" />;
  if (utilisateur?.changement_requis) return <Redirect href="/mot-de-passe" />;
  return (
    <FournisseurTournee key={compte.id} compteId={compte.id}>
      <Stack screenOptions={{ headerShown: false }} />
    </FournisseurTournee>
  );
}
