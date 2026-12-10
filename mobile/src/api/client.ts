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

type Options = { methode?: 'GET' | 'POST' | 'PATCH'; json?: object; formulaire?: FormData };

export async function appeler<T>(chemin: string, { methode = 'GET', json, formulaire }: Options = {}): Promise<T> {
  let reponse: Response;
  try {
    reponse = await fetch(API_URL + chemin, {
      method: methode,
      headers: { Accept: 'application/json', ...enteteAuth(), ...(json ? { 'Content-Type': 'application/json' } : {}) },
      body: formulaire ?? (json ? JSON.stringify(json) : undefined),
    });
  } catch {
    throw new ErreurApi(0, 'reseau', 'Pas de connexion au serveur. Vérifie ton réseau.');
  }

  const corps = await reponse.json().catch(() => null);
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
