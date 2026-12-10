import { File } from 'expo-file-system';

import { API_URL, appeler, enteteAuth } from './client';
import type { Taille, Utilisateur } from './endpoints';

export type EtatTournee = 'planifiee' | 'en_cours' | 'terminee';
export type EtatEtape = 'a_faire' | 'fait' | 'impossible';

export type Etape = {
  id: number;
  ordre: number;
  statut: EtatEtape;
  motif: string | null;
  fait_le: string | null;
  signalement: {
    id: number;
    reference: string;
    latitude: number;
    longitude: number;
    quartier: string | null;
    repere: string | null;
    commentaire: string | null;
    type: string;
    couleur_hex: string;
    taille: Taille;
    priorite: 'haute' | 'moyenne' | 'basse';
    nb_confirmations: number;
    cree_le: string;
  };
};

export type Tournee = {
  id: number;
  reference: string;
  statut: EtatTournee;
  date: string;
  distance_km: number;
  demarree_le: string | null;
  terminee_le: string | null;
  etapes: Etape[];
};

export type Journee = {
  equipe: { nom: string; vehicule: string | null } | null;
  depot: { libelle: string; lat: number; lng: number };
  tournee: Tournee | null;
};

export type Bilan = {
  ramasses: number;
  traitees: number;
  delai_secondes: number | null;
  km: number | null;
  tournees: { reference: string; date: string; etapes: number; distance_km: number }[];
};

export const connexionAgent = (telephone: string, motDePasse: string) =>
  appeler<{ jeton: string; utilisateur: Utilisateur }>('/auth/connexion', {
    methode: 'POST',
    json: { telephone, mot_de_passe: motDePasse },
  });

export const changerMotDePasse = (actuel: string, nouveau: string) =>
  appeler<{ jeton: string }>('/auth/mot-de-passe', { methode: 'POST', json: { actuel, nouveau } });

export const tourneeDuJour = () => appeler<Journee>('/agent/tournee-du-jour');
export const demarrer = (id: number) => appeler<Journee>(`/agent/tournees/${id}/demarrer`, { methode: 'POST' });
export const terminer = (id: number) => appeler<Journee>(`/agent/tournees/${id}/terminer`, { methode: 'POST' });
export const impossible = (etapeId: number, motif: string) =>
  appeler<Journee>(`/agent/etapes/${etapeId}/impossible`, { methode: 'POST', json: { motif } });

export function ramasse(etapeId: number, photo: string, remarque: string) {
  const formulaire = new FormData();
  formulaire.append('photo', new File(photo) as unknown as Blob);
  formulaire.append('remarque', remarque);
  return appeler<Journee>(`/agent/etapes/${etapeId}/fait`, { methode: 'POST', formulaire });
}

export const bilan = () => appeler<Bilan>('/agent/bilan');

export const photoAvant = (signalementId: number) => ({
  uri: `${API_URL}/agent/signalements/${signalementId}/photo`,
  headers: enteteAuth(),
});
