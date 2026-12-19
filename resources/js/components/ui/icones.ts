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
    argent: 'M3 7h18v10H3zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM6 10v4M18 10v4',
    caf: 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 21h18',
    entrer: 'M14 4h5v16h-5M3 12h11M10 8l4 4-4 4',
    modifier: 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4',
    calendrier: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
    envoyer: 'M4 6h16v12H4zM4 7l8 6 8-6',
    sortir: 'M10 4H5v16h5M8 12h12M16 8l4 4-4 4',
    cloche: 'M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0',
    photo: 'M4 8h4l2-3h4l2 3h4v11H4zM12 17a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z',
    cadenas: 'M6 11h12v10H6zM8 11V8a4 4 0 0 1 8 0v3',
} as const;

export type NomIcone = keyof typeof traces;
