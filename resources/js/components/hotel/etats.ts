// Couleur ET mot pour chaque état (charte : jamais une couleur seule)
import type { EtatFacture, LigneDepot, LigneLocataire } from '@/types/hotel';
import { euros } from '@/utils/argent';

export interface Etiquette {
    texte: string;
    classes: string;
}

const tons = {
    ajour: 'bg-ajour-fond text-ajour',
    retard: 'bg-retard text-white',
    caf: 'bg-caf text-white',
    neutre: 'bg-bordure text-texte',
};

export const etatsFacture: Record<EtatFacture, Etiquette> = {
    payee: { texte: 'Payée', classes: tons.ajour },
    a_payer: { texte: 'À payer', classes: tons.neutre },
    retard: { texte: 'En retard', classes: tons.retard },
    caf: { texte: 'CAF attendue', classes: tons.caf },
    annulee: { texte: 'Annulée', classes: tons.neutre },
};

export const etatsDepot: Record<LigneDepot['etat'], Etiquette> = {
    solde: { texte: 'Soldé', classes: tons.ajour },
    a_payer: { texte: 'À payer', classes: tons.neutre },
    annule: { texte: 'Annulé', classes: tons.neutre },
};

export function etatLocataire(locataire: Pick<LigneLocataire, 'retard_cents' | 'caf_cents' | 'caf_retard_cents'> & { parti?: boolean; reserve?: boolean }): Etiquette {
    if (locataire.reserve) {
        return { texte: 'Réservée', classes: tons.neutre };
    }
    if (locataire.retard_cents > 0) {
        return { texte: `Doit ${euros(locataire.retard_cents)}`, classes: tons.retard };
    }
    // Le locataire a payé sa part : ce n'est pas lui qui doit
    if (locataire.caf_retard_cents > 0) {
        return { texte: `CAF en retard ${euros(locataire.caf_retard_cents)}`, classes: tons.retard };
    }
    if (locataire.caf_cents > 0) {
        return { texte: `CAF attendue ${euros(locataire.caf_cents)}`, classes: tons.caf };
    }

    return { texte: locataire.parti ? 'Rien à payer' : 'À jour', classes: tons.ajour };
}
