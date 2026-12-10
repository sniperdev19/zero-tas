import { File, Paths } from 'expo-file-system';
import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';

import * as api from '../api/agent';
import { ErreurApi, message } from '../api/client';

/**
 * Tournee du jour et file d'envoi (architecture.md §3.2). Toute action passe par la file, ecrite sur
 * le telephone, puis part dans l'ordre : le reseau peut manquer sans rien faire perdre a l'agent.
 */
export type Action =
  | { cle: string; type: 'demarrer'; tourneeId: number }
  | { cle: string; type: 'terminer'; tourneeId: number }
  | { cle: string; type: 'impossible'; etapeId: number; motif: string; reference: string }
  | { cle: string; type: 'fait'; etapeId: number; photo: string; remarque: string; reference: string };

type NouvelleAction = Action extends infer A ? (A extends Action ? Omit<A, 'cle'> : never) : never;

export type Refus = { cle: string; texte: string };

type Contenu = { journee: api.Journee | null; file: Action[]; refus: Refus[] };

type Valeur = {
  /** Etat affiche : celui du serveur, plus les actions pas encore envoyees. */
  journee: api.Journee | null;
  enAttente: number;
  refus: Refus[];
  chargement: boolean;
  erreur: string;
  actualiser: () => Promise<void>;
  ajouter: (action: NouvelleAction) => Promise<void>;
  oublierRefus: () => void;
};

const Contexte = createContext<Valeur | null>(null);
const DELAI_RENVOI_MS = 20_000;

const envoyer = (a: Action): Promise<api.Journee> => {
  switch (a.type) {
    case 'demarrer':
      return api.demarrer(a.tourneeId);
    case 'terminer':
      return api.terminer(a.tourneeId);
    case 'impossible':
      return api.impossible(a.etapeId, a.motif);
    case 'fait':
      return api.ramasse(a.etapeId, a.photo, a.remarque);
  }
};

const supprimerPhoto = (a: Action) => {
  if (a.type !== 'fait') return;
  const fichier = new File(a.photo);
  if (fichier.exists) fichier.delete();
};

const libelle = (a: Action) =>
  a.type === 'demarrer' ? 'Démarrage' : a.type === 'terminer' ? 'Fin de tournée' : a.reference;

/** Applique les actions en attente par-dessus la derniere reponse du serveur. */
function projeter(journee: api.Journee | null, file: Action[]): api.Journee | null {
  if (!journee?.tournee) return journee;
  const tournee = { ...journee.tournee, etapes: journee.tournee.etapes.map((e) => ({ ...e })) };
  for (const a of file) {
    if (a.type === 'demarrer' && a.tourneeId === tournee.id && tournee.statut === 'planifiee') {
      tournee.statut = 'en_cours';
    } else if (a.type === 'terminer' && a.tourneeId === tournee.id) {
      tournee.statut = 'terminee';
    } else if (a.type === 'fait' || a.type === 'impossible') {
      const etape = tournee.etapes.find((e) => e.id === a.etapeId);
      if (!etape) continue;
      etape.statut = a.type === 'fait' ? 'fait' : 'impossible';
      etape.motif = a.type === 'impossible' ? a.motif : null;
    }
  }
  return { ...journee, tournee };
}

export function FournisseurTournee({ compteId, children }: { compteId: number; children: ReactNode }) {
  const [contenu, setContenu] = useState<Contenu>({ journee: null, file: [], refus: [] });
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState('');
  const courant = useRef(contenu);
  const envoiEnCours = useRef(false);
  const fichier = useRef(new File(Paths.document, `tournee-${compteId}.json`));
  const ecritures = useRef(Promise.resolve());

  /** Une seule source de verite, ecrite sur le telephone dans l'ordre des changements. */
  const modifier = useCallback((changement: (c: Contenu) => Contenu) => {
    courant.current = changement(courant.current);
    setContenu(courant.current);
    const texte = JSON.stringify(courant.current);
    ecritures.current = ecritures.current.then(async () => {
      await fichier.current.write(texte);
    }).catch(() => {});
    return ecritures.current;
  }, []);

  const vider = useCallback(async () => {
    if (envoiEnCours.current) return;
    envoiEnCours.current = true;
    try {
      while (courant.current.file.length > 0) {
        const action = courant.current.file[0];
        try {
          const journee = await envoyer(action);
          supprimerPhoto(action);
          await modifier((c) => ({ ...c, journee, file: c.file.filter((a) => a.cle !== action.cle) }));
          setErreur('');
        } catch (e) {
          const statut = e instanceof ErreurApi ? e.statut : -1;
          // Reseau, serveur ou session : on garde l'action et on reessaiera.
          if (statut === 0 || statut === 401 || statut === 403 || statut === 429 || statut >= 500) break;
          supprimerPhoto(action);
          await modifier((c) => ({
            ...c,
            // Un refus ne doit pas laisser terminer une tournee dont un tas n'est pas enregistre.
            file: c.file.filter((a) => a.cle !== action.cle && a.type !== 'terminer'),
            refus: [...c.refus, { cle: action.cle, texte: `${libelle(action)} : ${message(e)}` }],
          }));
        }
      }
    } finally {
      envoiEnCours.current = false;
    }
  }, [modifier]);

  const actualiser = useCallback(async () => {
    await vider();
    if (courant.current.file.length > 0) return;
    const avant = courant.current.journee;
    try {
      const journee = await api.tourneeDuJour();
      // Un envoi a abouti entre-temps : sa reponse est plus recente que celle-ci.
      if (courant.current.journee !== avant) return;
      await modifier((c) => ({ ...c, journee }));
      setErreur('');
    } catch (e) {
      setErreur(message(e));
    }
  }, [modifier, vider]);

  const ajouter = useCallback(
    async (nouvelle: NouvelleAction) => {
      const cle = `${Date.now()}-${Math.round(Math.random() * 1e6)}`;
      let action = { ...nouvelle, cle } as Action;
      if (action.type === 'fait') {
        // Copie hors du cache, que le systeme peut vider avant le retour du reseau.
        const copie = new File(Paths.document, `ramasse-${cle}.jpg`);
        await new File(action.photo).copy(copie);
        action = { ...action, photo: copie.uri };
      }
      await modifier((c) => ({ ...c, file: [...c.file, action] }));
      void vider();
    },
    [modifier, vider],
  );

  const oublierRefus = useCallback(() => void modifier((c) => ({ ...c, refus: [] })), [modifier]);

  useEffect(() => {
    (async () => {
      try {
        if (fichier.current.exists) {
          courant.current = JSON.parse(await fichier.current.text()) as Contenu;
          setContenu(courant.current);
        }
      } catch {
        // Fichier illisible : on repart de la reponse du serveur.
      }
      await actualiser();
      setChargement(false);
    })();
    const retour = AppState.addEventListener('change', (etat) => etat === 'active' && void actualiser());
    const minuterie = setInterval(() => courant.current.file.length > 0 && void actualiser(), DELAI_RENVOI_MS);
    return () => {
      retour.remove();
      clearInterval(minuterie);
    };
  }, [actualiser]);

  return (
    <Contexte.Provider
      value={{
        journee: projeter(contenu.journee, contenu.file),
        enAttente: contenu.file.length,
        refus: contenu.refus,
        chargement,
        erreur,
        actualiser,
        ajouter,
        oublierRefus,
      }}
    >
      {children}
    </Contexte.Provider>
  );
}

export function useTournee(): Valeur {
  const valeur = useContext(Contexte);
  if (!valeur) throw new Error('FournisseurTournee manquant');
  return valeur;
}
