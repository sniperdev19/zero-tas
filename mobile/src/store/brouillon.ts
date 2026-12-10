import type { Position } from '../api/endpoints';

// Signalement en cours de saisie, entre l'ecran photo et le formulaire.
let brouillon: { photo: string; position: Position | null } | null = null;

export const garderBrouillon = (valeur: typeof brouillon) => {
  brouillon = valeur;
};
export const lireBrouillon = () => brouillon;
