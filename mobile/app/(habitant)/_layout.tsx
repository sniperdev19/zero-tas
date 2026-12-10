import { Redirect, Stack } from 'expo-router';

import { useSession } from '../../src/store/session';

export default function Habitant() {
  const { pret, connecte, compte } = useSession();
  if (pret && !connecte) return <Redirect href="/bienvenue" />;
  if (compte?.role === 'agent') return <Redirect href="/tournee" />;
  return <Stack screenOptions={{ headerShown: false }} />;
}
