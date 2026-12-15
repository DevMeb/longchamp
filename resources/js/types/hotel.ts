// Données envoyées par app/Hotel/Services/RoomDirectory.php
export interface Chambre {
    numero: string;
    zone: string;
    equipement: string;
    partagee: boolean;
    wc: boolean;
    prix_seul_cents: number;
    prix_deux_cents: number | null;
    occupant: { nom: string; loyer_cents: number | null; depuis: string } | null;
}

export interface Zone {
    code: string;
    nom: string;
    chambres: Chambre[];
}

export interface Location {
    nom: string;
    periode: string;
    loyer_cents: number | null;
}
