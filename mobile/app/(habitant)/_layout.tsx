import { Redirect, router, Stack } from 'expo-router';
import { useEffect } from 'react';

import { activerPush, ecouterNotifications } from '../../src/push';
import { useSession } from '../../src/store/session';

export default function Habitant() {
  const { pret, connecte, compte } = useSession();
  const habitant = pret && connecte && compte?.role === 'habitant';

  useEffect(() => {
    if (!habitant) return;
    // Un echec (hors connexion, autorisation refusee) sera retente a la prochaine ouverture.
    activerPush().catch(() => {});
    return ecouterNotifications((id) => router.push({ pathname: '/signalement/[id]', params: { id } }));
  }, [habitant]);

  if (pret && !connecte) return <Redirect href="/bienvenue" />;
  if (compte?.role === 'agent') return <Redirect href="/tournee" />;
  return <Stack screenOptions={{ headerShown: false }} />;
}
