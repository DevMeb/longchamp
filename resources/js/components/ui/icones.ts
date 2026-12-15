// Tracés repris des maquettes (~/DevMeb/docs/specs/hotel-maquettes/ecrans/)
export const traces = {
    accueil: 'M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
    facture: 'M6 3h9l4 4v14H6zM9 12h7M9 16h7',
    locataire: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c1-4 4-6 8-6s7 2 8 6',
    chambre: 'M3 19V7M3 13h18v6M21 19v-3M3 13h6v-3h7a5 5 0 0 1 5 5',
    haut: 'M6 15l6-6 6 6',
    bas: 'M6 9l6 6 6-6',
    retour: 'M15 5l-7 7 7 7',
    suite: 'M9 5l7 7-7 7',
    coche: 'M5 12l5 5 9-10',
    info: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 11v5M12 7.5v.5',
    cadenas: 'M6 11h12v10H6zM8 11V8a4 4 0 0 1 8 0v3',
} as const;

export type NomIcone = keyof typeof traces;
