// Données envoyées par app/Hotel/Services (RoomDirectory, TenantDirectory, InvoiceDirectory)
export interface Chambre {
    numero: string;
    zone: string;
    equipement: string;
    partagee: boolean;
    wc: boolean;
    prix_seul_cents: number;
    prix_deux_cents: number | null;
    occupant: { sejour: number; nom: string; loyer_cents: number | null; depuis: string; reserve: boolean; retard_cents: number; caf_cents: number; caf_retard_cents: number } | null;
}

export interface Zone {
    code: string;
    nom: string;
    chambres: Chambre[];
}

export interface Location {
    sejour: number;
    nom: string;
    periode: string;
    loyer_cents: number | null;
}

/** Ligne d'une liste de locataires */
export interface LigneLocataire {
    id: number;
    nom: string;
    chambre: string | null;
    parti: boolean;
    /** Chambre réservée, pas encore entré */
    reserve: boolean;
    detail: string;
    retard_cents: number;
    a_payer_cents: number;
    caf_cents: number;
    caf_retard_cents: number;
}

export interface Paiement {
    id: number;
    cents: number;
    qui: string;
    comment: 'Espèces' | 'Virement' | null;
    date: string;
    caution: boolean;
    annule: boolean;
    recu: string | null;
}

export type EtatFacture = 'retard' | 'a_payer' | 'caf' | 'payee' | 'annulee';

export interface LigneFacture {
    id: number;
    numero: string;
    nom: string;
    chambre: string | null;
    titre: string;
    sorte: string;
    periode: string | null;
    echeance: string;
    total_cents: number;
    reste_cents: number;
    caf_cents: number;
    etat: EtatFacture;
}

/** Contrat signé (ContractDirectory::row) */
export interface LigneContrat {
    id: number;
    numero: string;
    date: string;
    a_photographier: boolean;
    remplace: boolean;
}

/** Demande de dépôt de garantie (TenantDirectory::depositRow) */
export interface LigneDepot {
    id: number;
    numero: string;
    nom: string;
    chambre: string | null;
    cents: number;
    date: string;
    etat: 'a_payer' | 'solde' | 'annule';
}

/** Tuteur à qui envoyer une facture (Invoice::guardianToSend) */
export interface TuteurFacture {
    nom: string;
    adresses: string[];
    sejour: number;
}

export type SituationCaf = 'none' | 'paid_to_tenant' | 'pending' | 'paid_to_hotel';

export interface FicheLocataire extends LigneLocataire {
    prenom: string;
    nom_complet: string;
    telephone: string | null;
    zone: string | null;
    depart_prevu: string | null;
    sortie_annulable: boolean;
    caution: { cents: number; choix: 'returned' | 'kept_for_debt' | 'partially_kept' | null; rendue_cents: number | null; gardee_cents: number | null; motif: string | null } | null;
    tuteur: { nom: string; telephone: string | null; adresses: { nom: string; email: string | null }[] } | null;
    caf: SituationCaf;
    solde_cents: number;
    trop_percu_cents: number;
    a_decider_cents: number;
    loyer: {
        cents: number | null;
        personnes: number | null;
        jour: number | null;
        arrivee: string;
        caf_habituel_cents: number | null;
        part_habituelle_cents: number | null;
        prevu: { cents: number; des: string } | null;
    };
    ce_mois: { periode: string; loyer_cents: number; locataire_cents: number; caf_cents: number; reste_cents: number } | null;
    paiements: Paiement[];
    remboursements: { id: number; cents: number; date: string }[];
    depot: LigneDepot | null;
    factures: LigneFacture[];
    etat_des_lieux: EtatDesLieuxLocataire;
    sortie: SortieEtatDesLieux | null;
    contrats: LigneContrat[];
    contrat_valide: boolean;
    attestations: { id: number; date: string }[];
    identite: boolean;
}

export type EtatElement = 'good' | 'worn' | 'damaged' | 'replace' | 'broken';

export interface ElementChambre {
    id: number;
    titre: string;
    autre: boolean;
    etat: EtatElement;
    /** Sortie : son état à l'entrée, s'il est connu */
    avant: string | null;
    remarque: string;
    photos: number[];
}

/** Écran d'un état des lieux (InspectionDirectory::page) */
export interface PageEtatDesLieux {
    id: number;
    sortie: boolean;
    entree: { id: number; cles: number | null; badges: number | null } | null;
    ecarts: { code: string; titre: string; quantite: number; texte: string; facturer: boolean; facture: string | null }[];
    present: boolean;
    sejour: number;
    prenom: string;
    nom: string;
    chambre: string;
    cles: number | null;
    /** Vide sur un état des lieux d'avant le 30/12/2026 */
    badges: number | null;
    etape: 'en_cours' | 'papier' | 'fait';
    remplace: boolean;
    mode: 'screen' | 'paper' | 'refused' | null;
    motif: string | null;
    pages: number[];
    /** Contrat signé en même temps */
    contrat: number | null;
    empreinte: string;
    elements: ElementChambre[];
}

/** État des lieux de sortie de la chambre qu'il quitte (InspectionDirectory::exitOf) */
export interface SortieEtatDesLieux {
    etape: 'a_faire' | 'en_cours' | 'papier' | 'fait';
    id: number | null;
    avec_entree: boolean;
    a_facturer: number;
}

/** Fiche et fin d'entrée (InspectionDirectory::forStay) */
export interface EtatDesLieuxLocataire {
    etape: 'a_faire' | 'en_cours' | 'papier' | 'fait' | null;
    id: number | null;
    rappeler: boolean;
    liste: { id: number; sortie: boolean; date: string; mode: 'screen' | 'paper' | 'refused' | null; remplace: boolean; pages: number[] }[];
}
