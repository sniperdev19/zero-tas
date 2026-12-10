import * as SecureStore from 'expo-secure-store';
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';

import { definirJeton, quandSessionExpire } from '../api/client';
import { deconnexion, moi, type Utilisateur } from '../api/endpoints';

const CLE = 'zerotas_jeton';

type Session = {
  pret: boolean;
  connecte: boolean;
  utilisateur: Utilisateur | null;
  connecter: (jeton: string, utilisateur: Utilisateur) => Promise<void>;
  deconnecter: () => Promise<void>;
  rafraichir: () => Promise<void>;
};

const Contexte = createContext<Session | null>(null);

export function FournisseurSession({ children }: { children: ReactNode }) {
  const [pret, setPret] = useState(false);
  const [connecte, setConnecte] = useState(false);
  const [utilisateur, setUtilisateur] = useState<Utilisateur | null>(null);

  const oublier = useCallback(async () => {
    definirJeton(null);
    setConnecte(false);
    setUtilisateur(null);
    await SecureStore.deleteItemAsync(CLE);
  }, []);

  const rafraichir = useCallback(async () => {
    setUtilisateur(await moi());
  }, []);

  useEffect(() => {
    quandSessionExpire(() => void oublier());
    SecureStore.getItemAsync(CLE)
      .then(async (jeton) => {
        if (!jeton) return;
        definirJeton(jeton);
        setConnecte(true);
        // Sans reseau on reste connecte ; un jeton refuse declenche oublier().
        await rafraichir().catch(() => {});
      })
      .finally(() => setPret(true));
  }, [oublier, rafraichir]);

  const connecter = useCallback(async (jeton: string, u: Utilisateur) => {
    await SecureStore.setItemAsync(CLE, jeton);
    definirJeton(jeton);
    setUtilisateur(u);
    setConnecte(true);
  }, []);

  const deconnecter = useCallback(async () => {
    await deconnexion().catch(() => {});
    await oublier();
  }, [oublier]);

  return (
    <Contexte.Provider value={{ pret, connecte, utilisateur, connecter, deconnecter, rafraichir }}>
      {children}
    </Contexte.Provider>
  );
}

export function useSession(): Session {
  const session = useContext(Contexte);
  if (!session) throw new Error('FournisseurSession manquant');
  return session;
}
