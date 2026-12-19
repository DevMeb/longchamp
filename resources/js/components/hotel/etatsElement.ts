import type { EtatElement } from '@/types/hotel';

/** Mêmes mots que App\Hotel\Enums\ItemState, imprimés sur le PDF. */
export const etatsElement: Record<EtatElement, string> = {
    good: 'Bon',
    worn: 'Usé',
    damaged: 'Abîmé',
    replace: 'À changer',
    broken: 'En panne',
};
