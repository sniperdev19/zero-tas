import { Redirect, Stack } from 'expo-router';

import { accueil, useSession } from '../../src/store/session';

export default function Auth() {
  const { connecte, compte } = useSession();
  if (connecte) return <Redirect href={accueil(compte)} />;
  return <Stack screenOptions={{ headerShown: false }} />;
}
