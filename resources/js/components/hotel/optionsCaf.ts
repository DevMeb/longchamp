// Trois réponses pour le patron (V1Entrer5, V1SituationCAF). « Pas d'APL » et « APL versée au locataire »
// ont le même effet pour l'hôtel : le locataire paie le loyer complet.
import type { SituationCaf } from '@/types/hotel';

export const optionsCaf = (prenom: string): { valeur: SituationCaf; titre: string; detail: string }[] => [
    { valeur: 'none', titre: "Pas d'APL", detail: `ou la CAF la verse à ${prenom}` },
    { valeur: 'pending', titre: 'Dossier CAF en cours', detail: `${prenom} paie le loyer complet en attendant` },
    { valeur: 'paid_to_hotel', titre: "La CAF paie l'hôtel", detail: `${prenom} paie seulement sa part` },
];
