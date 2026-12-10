import { File } from 'expo-file-system';

import { API_URL, appeler, enteteAuth } from './client';

export type Statut = 'en_attente' | 'valide' | 'assigne' | 'ramasse' | 'rejete' | 'doublon' | 'impossible';
export type Taille = 'petit' | 'moyen' | 'gros';

export type Totaux = { total: number; ramasses: number; en_cours: number; confirmations: number };

export type Utilisateur = {
  id: number;
  role: string;
  nom: string;
  prenoms: string;
  telephone: string;
  changement_requis: boolean;
  quartier_id: number | null;
  notifications_non_lues: number;
  totaux: Totaux;
};

export type Signalement = {
  id: number;
  reference: string;
  statut: Statut;
  type: string;
  couleur_hex: string;
  taille: Taille;
  quartier: string | null;
  latitude: number;
  longitude: number;
  cree_le: string;
};

export type Voisin = Signalement & {
  distance_m: number;
  a_photo: boolean;
  est_le_mien: boolean;
  deja_confirme: boolean;
};

export type Detail = Signalement & {
  repere: string | null;
  commentaire: string | null;
  motif: string | null;
  nb_confirmations: number;
  photos: string[];
  tournee: { equipe: string; date_prevue: string } | null;
  historique: { statut: Statut; commentaire: string | null; le: string }[];
};

export type Referentiels = {
  types_dechets: { id: number; code: string; libelle: string; couleur_hex: string }[];
  quartiers: { id: number; nom: string; centre_lat: number; centre_lng: number }[];
};

export type Notification = {
  id: number;
  signalement_id: number | null;
  titre: string;
  message: string;
  lu: boolean;
  cree_le: string;
};

export type Position = { latitude: number; longitude: number; precision: number | null };

export const demanderCode = (telephone: string) =>
  appeler<{ expire_dans: number }>('/auth/code', { methode: 'POST', json: { telephone, consentement: true } });

export const verifierCode = (telephone: string, code: string) =>
  appeler<{ jeton: string; utilisateur: Utilisateur }>('/auth/verifier', {
    methode: 'POST',
    json: { telephone, code, consentement: true },
  });

export const deconnexion = (jetonPush: string | null) =>
  appeler<null>('/auth/deconnexion', { methode: 'POST', json: jetonPush ? { jeton_push: jetonPush } : undefined });
export const moi = () => appeler<Utilisateur>('/moi');
export const modifierProfil = (champs: { nom?: string; prenoms?: string; quartier_id?: number }) =>
  appeler<Utilisateur>('/moi', { methode: 'PATCH', json: champs });
export const referentiels = () => appeler<Referentiels>('/referentiels');

export const verifierDoublon = ({ latitude, longitude }: Position) =>
  appeler<{ quartier: { id: number; nom: string } | null; doublons: Voisin[] }>('/signalements/verifier-doublon', {
    methode: 'POST',
    json: { latitude, longitude },
  });

export function envoyerSignalement(s: {
  photo: string;
  position: Position;
  typeId: number;
  taille: Taille;
  repere: string;
}) {
  const formulaire = new FormData();
  // File implemente Blob : c'est la forme attendue par le fetch d'Expo.
  formulaire.append('photo', new File(s.photo) as unknown as Blob);
  formulaire.append('latitude', String(s.position.latitude));
  formulaire.append('longitude', String(s.position.longitude));
  if (s.position.precision !== null) {
    formulaire.append('precision_m', String(Math.min(65535, Math.round(s.position.precision))));
  }
  formulaire.append('type_dechet_id', String(s.typeId));
  formulaire.append('taille', s.taille);
  formulaire.append('repere', s.repere);

  return appeler<Signalement>('/signalements', { methode: 'POST', formulaire });
}

export const mesSignalements = (page = 1) =>
  appeler<{ signalements: Signalement[]; page: number; pages: number; totaux: Totaux }>(
    `/signalements/miens?page=${page}`,
  );
export const proches = ({ latitude, longitude }: Position) =>
  appeler<Voisin[]>(`/signalements/proches?lat=${latitude}&lng=${longitude}`);
export const detail = (id: number) => appeler<Detail>(`/signalements/${id}`);
export const confirmer = (id: number) =>
  appeler<{ nb_confirmations: number }>(`/signalements/${id}/confirmer`, { methode: 'POST' });

/** La photo n'est servie qu'avec le jeton. */
export const sourcePhoto = (id: number) => ({ uri: `${API_URL}/signalements/${id}/photo`, headers: enteteAuth() });

export const notifications = () => appeler<Notification[]>('/notifications');
export const lireNotification = (id: number) => appeler<null>(`/notifications/${id}/lu`, { methode: 'POST' });
export const toutLire = () => appeler<null>('/notifications/lu', { methode: 'POST' });
