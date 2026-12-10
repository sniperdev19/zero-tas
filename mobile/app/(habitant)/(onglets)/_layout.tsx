import { Feather } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { Tabs } from 'expo-router/js-tabs';
import { View } from 'react-native';

import { couleurs, police } from '../../../src/theme';

export default function Onglets() {
  const router = useRouter();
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
      <Tabs.Screen name="accueil" options={{ title: 'Accueil', tabBarIcon: icone('home') }} />
      <Tabs.Screen
        name="photo"
        options={{
          title: 'Signaler',
          tabBarIcon: () => (
            <View style={{ width: 52, height: 52, marginTop: -20, borderRadius: 26, backgroundColor: couleurs.vert, alignItems: 'center', justifyContent: 'center' }}>
              <Feather name="camera" size={24} color={couleurs.blanc} />
            </View>
          ),
        }}
        listeners={{
          tabPress: (e) => {
            e.preventDefault();
            router.push('/signaler');
          },
        }}
      />
      <Tabs.Screen name="mes-signalements" options={{ title: 'Suivi', tabBarIcon: icone('list') }} />
      <Tabs.Screen name="profil" options={{ title: 'Profil', tabBarIcon: icone('user') }} />
    </Tabs>
  );
}
