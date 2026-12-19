/**
 * Réduit une photo avant l'envoi (2000 px de côté au plus, JPEG) : envoi rapide sur un réseau mobile, et
 * jamais trop lourde pour le serveur. Si le navigateur ne sait pas la lire, l'original part tel quel et le
 * serveur décide.
 */
export async function reduirePhoto(fichier: File, nom = 'piece-identite.jpg', cote = 2000): Promise<File> {
    try {
        // from-image : remet la photo dans le bon sens
        const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
        const echelle = Math.min(1, cote / Math.max(image.width, image.height));
        const toile = document.createElement('canvas');
        toile.width = Math.max(1, Math.round(image.width * echelle));
        toile.height = Math.max(1, Math.round(image.height * echelle));
        toile.getContext('2d')?.drawImage(image, 0, 0, toile.width, toile.height);
        image.close();
        const blob = await new Promise<Blob | null>((resoudre) => { toile.toBlob(resoudre, 'image/jpeg', 0.85); });

        return blob ? new File([blob], nom, { type: 'image/jpeg' }) : fichier;
    } catch {
        return fichier;
    }
}
