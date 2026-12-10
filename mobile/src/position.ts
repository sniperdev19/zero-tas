import * as Location from 'expo-location';
import { useEffect, useState } from 'react';

export type Point = { latitude: number; longitude: number };

/** Position de l'agent, suivie tant que l'ecran est ouvert ; null sans autorisation. */
export function useMaPosition(): Point | null {
  const [position, setPosition] = useState<Point | null>(null);

  useEffect(() => {
    let fin = false;
    let suivi: Location.LocationSubscription | undefined;
    (async () => {
      const { granted } = await Location.requestForegroundPermissionsAsync();
      if (!granted) return;
      suivi = await Location.watchPositionAsync(
        { accuracy: Location.Accuracy.High, distanceInterval: 5 },
        ({ coords }) => setPosition({ latitude: coords.latitude, longitude: coords.longitude }),
      );
      if (fin) suivi.remove();
    })().catch(() => {});
    return () => {
      fin = true;
      suivi?.remove();
    };
  }, []);

  return position;
}

/** Distance a vol d'oiseau en metres. */
export function distance(a: Point, b: Point): number {
  const rad = (d: number) => (d * Math.PI) / 180;
  const h =
    Math.sin(rad(b.latitude - a.latitude) / 2) ** 2 +
    Math.cos(rad(a.latitude)) * Math.cos(rad(b.latitude)) * Math.sin(rad(b.longitude - a.longitude) / 2) ** 2;
  return 2 * 6371000 * Math.asin(Math.sqrt(h));
}

export const distanceAffichee = (metres: number) =>
  metres < 1000 ? `${Math.round(metres)} m` : `${(metres / 1000).toFixed(1).replace('.', ',')} km`;
