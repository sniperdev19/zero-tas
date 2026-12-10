import { isRunningInExpoGo } from 'expo';
import Constants from 'expo-constants';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { appeler } from './api/client';

const CLE = 'zerotas_push';

/**
 * Les notifications a distance ont ete retirees d'Expo Go (SDK 53) : le module n'est charge que dans
 * une application construite (development build ou production), sinon il n'est jamais importe.
 */
function module_(): typeof import('expo-notifications') | null {
  if (Platform.OS === 'web' || isRunningInExpoGo()) return null;
  return require('expo-notifications') as typeof import('expo-notifications');
}

/** Demande l'autorisation puis enregistre le telephone aupres du serveur. Sans effet si indisponible. */
export async function activerPush(): Promise<void> {
  const notifications = module_();
  // Identifiant du projet Expo, ajoute a app.json par `eas init`.
  const projectId: string | undefined = Constants.easConfig?.projectId ?? Constants.expoConfig?.extra?.eas?.projectId;
  if (!notifications || !projectId) return;

  if (Platform.OS === 'android') {
    await notifications.setNotificationChannelAsync('default', {
      name: 'Suivi des signalements',
      importance: notifications.AndroidImportance.HIGH,
    });
  }
  let { status } = await notifications.getPermissionsAsync();
  if (status !== 'granted') ({ status } = await notifications.requestPermissionsAsync());
  if (status !== 'granted') return;

  const { data } = await notifications.getExpoPushTokenAsync({ projectId });
  await appeler('/appareils', { methode: 'POST', json: { jeton_push: data, plateforme: Platform.OS } });
  await SecureStore.setItemAsync(CLE, data);
}

/** Jeton enregistre sur ce telephone, a retirer a la deconnexion. */
export const jetonPush = () => SecureStore.getItemAsync(CLE);
export const oublierPush = () => SecureStore.deleteItemAsync(CLE);

/** Affiche les notifications recues et ouvre le signalement quand on en touche une. */
export function ecouterNotifications(ouvrir: (signalementId: number) => void): () => void {
  const notifications = module_();
  if (!notifications) return () => {};

  notifications.setNotificationHandler({
    handleNotification: async () => ({
      shouldShowBanner: true,
      shouldShowList: true,
      shouldPlaySound: false,
      shouldSetBadge: false,
    }),
  });
  const traiter = (reponse: ReturnType<typeof notifications.getLastNotificationResponse>) => {
    const id = reponse?.notification.request.content.data?.signalement_id;
    if (typeof id !== 'number') return;
    notifications.clearLastNotificationResponse();
    ouvrir(id);
  };
  // Application ouverte par un appui sur la notification.
  traiter(notifications.getLastNotificationResponse());
  const abonnement = notifications.addNotificationResponseReceivedListener(traiter);

  return () => abonnement.remove();
}
