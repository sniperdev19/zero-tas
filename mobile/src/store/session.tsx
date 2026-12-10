import * as SecureStore from 'expo-secure-store';
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';

import { definirJeton, quandSessionExpire } from '../api/client';
import { deconnexion, moi, type Utilisateur } from '../api/endpoints';
import { jetonPush, oublierPush } from '../push';

const CLE = 'zerotas_jeton';
// Role et identifiant : un agent sans reseau doit retrouver son ecran et sa file d'envoi.
const CLE_COMPTE = 'zerotas_compte';

type Compte = { id: number; role: string };

type Session = {
  pret: boolean;
  connecte: boolean;
  utilisateur: Utilisateur | null;
  compte: Compte | null;
  connecter: (jeton: string, utilisateur: Utilisateur) => Promise<void>;
  deconnecter: () => Promise<void>;
  rafraichir: () => Promise<void>;
};

const Contexte = createContext<Session | null>(null);

export function FournisseurSession({ children }: { children: ReactNode }) {
  const [pret, setPret] = useState(false);
  const [connecte, setConnecte] = useState(false);
  const [utilisateur, setUtilisateur] = useState<Utilisateur | null>(null);
  const [compte, setCompte] = useState<Compte | null>(null);

  const retenir = useCallback(async (u: Utilisateur) => {
    const c = { id: u.id, role: u.role };
    setCompte(c);
    setUtilisateur(u);
    await SecureStore.setItemAsync(CLE_COMPTE, JSON.stringify(c));
  }, []);

  const oublier = useCallback(async () => {
    definirJeton(null);
    setConnecte(false);
    setUtilisateur(null);
    setCompte(null);
    await SecureStore.deleteItemAsync(CLE);
    await SecureStore.deleteItemAsync(CLE_COMPTE);
    await oublierPush();
  }, []);

  const rafraichir = useCallback(async () => {
    await retenir(await moi());
  }, [retenir]);

  useEffect(() => {
    quandSessionExpire(() => void oublier());
    SecureStore.getItemAsync(CLE)
      .then(async (jeton) => {
        if (!jeton) return;
        definirJeton(jeton);
        const enregistre = await SecureStore.getItemAsync(CLE_COMPTE);
        if (enregistre) setCompte(JSON.parse(enregistre) as Compte);
        setConnecte(true);
        // Sans reseau on reste connecte ; un jeton refuse declenche oublier().
        await rafraichir().catch(() => {});
      })
      .finally(() => setPret(true));
  }, [oublier, rafraichir]);

  const connecter = useCallback(async (jeton: string, u: Utilisateur) => {
    await SecureStore.setItemAsync(CLE, jeton);
    definirJeton(jeton);
    await retenir(u);
    setConnecte(true);
  }, [retenir]);

  const deconnecter = useCallback(async () => {
    await deconnexion(await jetonPush()).catch(() => {});
    await oublier();
  }, [oublier]);

  return (
    <Contexte.Provider value={{ pret, connecte, utilisateur, compte, connecter, deconnecter, rafraichir }}>
      {children}
    </Contexte.Provider>
  );
}

/** Ecran d'accueil selon le role ; les comptes enregistres avant ce suivi sont des habitants. */
export const accueil = (compte: { role: string } | null) => (compte?.role === 'agent' ? '/tournee' : '/accueil');

export function useSession(): Session {
  const session = useContext(Contexte);
  if (!session) throw new Error('FournisseurSession manquant');
  return session;
}
