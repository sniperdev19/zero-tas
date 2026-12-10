import { Feather } from '@expo/vector-icons';
import { Tabs } from 'expo-router/js-tabs';

import { couleurs, police } from '../../../src/theme';

export default function Onglets() {
  const icone = (nom: keyof typeof Feather.glyphMap) => ({ color }: { color: unknown }) => (
    <Feather name={nom} size={22} color={color as string} />
  );

  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: couleurs.vert,
        tabBarInactiveTintColor: couleurs.gris,
        tabBarLabelStyle: { fontFamily: police.demi, fontSize: 11 },
      }}
    >
      <Tabs.Screen name="tournee" options={{ title: 'Tournée', tabBarIcon: icone('map') }} />
      <Tabs.Screen name="etapes" options={{ title: 'Étapes', tabBarIcon: icone('list') }} />
      <Tabs.Screen name="historique" options={{ title: 'Historique', tabBarIcon: icone('clock') }} />
      <Tabs.Screen name="agent-profil" options={{ title: 'Profil', tabBarIcon: icone('user') }} />
    </Tabs>
  );
}
