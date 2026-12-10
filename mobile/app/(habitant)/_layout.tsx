import { Redirect, Stack } from 'expo-router';

import { useSession } from '../../src/store/session';

export default function Habitant() {
  const { pret, connecte } = useSession();
  if (pret && !connecte) return <Redirect href="/bienvenue" />;
  return <Stack screenOptions={{ headerShown: false }} />;
}
