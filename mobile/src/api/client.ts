export const API_URL = process.env.EXPO_PUBLIC_API_URL ?? '';

export class ErreurApi extends Error {
  constructor(
    readonly statut: number,
    readonly code: string,
    message: string,
    readonly champs: Record<string, string> = {},
  ) {
    super(message);
  }
}

let jeton: string | null = null;
let surExpiration: () => void = () => {};

export function definirJeton(valeur: string | null): void {
  jeton = valeur;
}

export function quandSessionExpire(action: () => void): void {
  surExpiration = action;
}

export function enteteAuth(): Record<string, string> {
  return jeton ? { Authorization: `Bearer ${jeton}` } : {};
}

const DELAI_MS = 20_000;
const DELAI_PHOTO_MS = 90_000;

type Options = { methode?: 'GET' | 'POST' | 'PATCH'; json?: object; formulaire?: FormData };

export async function appeler<T>(chemin: string, { methode = 'GET', json, formulaire }: Options = {}): Promise<T> {
  // Sans limite, un envoi bloque sur un reseau faible n'aboutit ni n'echoue jamais.
  const arret = new AbortController();
  const minuterie = setTimeout(() => arret.abort(), formulaire ? DELAI_PHOTO_MS : DELAI_MS);
  const horsLigne = () => new ErreurApi(0, 'reseau', 'Pas de connexion au serveur. Vérifie ton réseau.');
  let reponse: Response;
  let corps;
  try {
    reponse = await fetch(API_URL + chemin, {
      method: methode,
      headers: { Accept: 'application/json', ...enteteAuth(), ...(json ? { 'Content-Type': 'application/json' } : {}) },
      body: formulaire ?? (json ? JSON.stringify(json) : undefined),
      signal: arret.signal,
    });
    corps = await reponse.json().catch(() => null);
    if (arret.signal.aborted) throw horsLigne();
  } catch {
    throw horsLigne();
  } finally {
    clearTimeout(minuterie);
  }
  if (!corps?.ok) {
    if (reponse.status === 401) surExpiration();
    const e = corps?.erreur ?? {};
    // Le premier message de champ est plus utile que « Certains champs sont invalides ».
    const champs: Record<string, string> = e.champs ?? {};
    throw new ErreurApi(
      reponse.status,
      e.code ?? 'erreur_serveur',
      Object.values(champs)[0] ?? e.message ?? 'Une erreur est survenue.',
      champs,
    );
  }

  return corps.data as T;
}

export function message(erreur: unknown): string {
  return erreur instanceof ErreurApi ? erreur.message : 'Une erreur est survenue.';
}
