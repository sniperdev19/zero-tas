export function telephoneAffiche(numero: string): string {
  return numero.replace(/^\+225/, '').replace(/(\d{2})(?=\d)/g, '$1 ');
}

export function ilYA(iso: string): string {
  const minutes = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60000));
  if (minutes < 1) return "à l'instant";
  if (minutes < 60) return `il y a ${minutes} min`;
  if (minutes < 1440) return `il y a ${Math.floor(minutes / 60)} h`;
  return `il y a ${Math.floor(minutes / 1440)} j`;
}

const deux = (n: number) => String(n).padStart(2, '0');

/** Les dates sont en UTC, qui est l'heure d'Abidjan. */
export function dateHeure(iso: string): string {
  const d = new Date(iso);
  return `${deux(d.getUTCDate())}/${deux(d.getUTCMonth() + 1)}/${d.getUTCFullYear()} · ${deux(d.getUTCHours())}:${deux(d.getUTCMinutes())}`;
}

export const jour = (date: string) => date.split('-').reverse().join('/');
