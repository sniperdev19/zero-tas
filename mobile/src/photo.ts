import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';

/** Compression avant envoi : 1600 px de large au plus, JPEG. */
export async function compresser(uri: string, largeur: number): Promise<string> {
  const traitement = ImageManipulator.manipulate(uri);
  if (largeur > 1600) traitement.resize({ width: 1600 });
  const image = await traitement.renderAsync();
  return (await image.saveAsync({ format: SaveFormat.JPEG, compress: 0.8 })).uri;
}
