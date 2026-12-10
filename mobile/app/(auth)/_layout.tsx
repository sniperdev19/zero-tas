import { Redirect, Stack } from 'expo-router';

import { useSession } from '../../src/store/session';

export default function Auth() {
  const { connecte } = useSession();
  if (connecte) return <Redirect href="/accueil" />;
  return <Stack screenOptions={{ headerShown: false }} />;
}
