import { Redirect } from 'expo-router';

import { accueil, useSession } from '../src/store/session';

export default function Entree() {
  const { pret, connecte, compte } = useSession();
  if (!pret) return null;
  return <Redirect href={connecte ? accueil(compte) : '/bienvenue'} />;
}
