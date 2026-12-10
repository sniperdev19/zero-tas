import { ScrollView } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Entete, Texte } from '../src/components/ui';
import { couleurs } from '../src/theme';

// Texte provisoire, tire de securite.md §5 : a faire valider avant la mise en production.
const SECTIONS = [
  ['Ce qui est collecté', "Ton nom, tes prénoms, ton numéro de téléphone et ton quartier. La photo et la position du tas, pas les tiennes."],
  ['Tes photos', "Les métadonnées de la photo sont supprimées. Ne photographie pas de personnes : une photo où quelqu'un est reconnaissable est rejetée."],
  ['Durée', 'Les photos sont supprimées 12 mois après le ramassage.'],
  ['Tes droits', 'Tu peux consulter et corriger tes informations, et demander la suppression de ton compte au service propreté.'],
  ["Conditions d'utilisation", "Signale uniquement de vrais tas d'ordures. Les faux signalements répétés entraînent la suspension du compte."],
];

export default function Confidentialite() {
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: couleurs.blanc }}>
      <Entete titre="Confidentialité" />
      <ScrollView contentContainerStyle={{ padding: 24, gap: 18 }}>
        <Texte couleur={couleurs.orange}>Version provisoire. Données traitées selon la loi ivoirienne n° 2013-450.</Texte>
        {SECTIONS.map(([titre, texte]) => (
          <Texte key={titre} style={{ lineHeight: 22 }}>
            <Texte poids="gras">{titre}{'\n'}</Texte>
            {texte}
          </Texte>
        ))}
      </ScrollView>
    </SafeAreaView>
  );
}
