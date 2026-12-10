import { Redirect } from 'expo-router';

import { useSession } from '../src/store/session';

export default function Entree() {
  const { pret, connecte } = useSession();
  if (!pret) return null;
  return <Redirect href={connecte ? '/accueil' : '/bienvenue'} />;
}
