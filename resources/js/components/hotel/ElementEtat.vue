<script setup lang="ts">
// Un élément de la chambre : fermé, son état ; ouvert, l'état, une remarque et ses photos.
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import { etatsElement } from '@/components/hotel/etatsElement';
import type { ElementChambre, EtatElement } from '@/types/hotel';

const props = defineProps<{ element: ElementChambre; adressePhotos: string; envoiPhoto: boolean; retraits: ReadonlySet<number> }>();
const emit = defineEmits<{ etat: [etat: EtatElement]; remarque: [texte: string]; photo: [fichier: File]; retirer: [photo: number] }>();

/** Même limite que AddInspectionPhoto::PAR_ELEMENT */
const PHOTOS = 2;

function choisirPhoto(evenement: Event): void {
    const champ = evenement.target as HTMLInputElement;
    const fichier = champ.files?.[0];
    // Vidé : reprendre la même photo doit marcher aussi
    champ.value = '';
    if (fichier) emit('photo', fichier);
}
</script>

<template>
    <details name="elements" class="group overflow-hidden rounded-2xl border-2 bg-white" :class="element.etat === 'good' ? 'border-bordure' : 'border-texte'">
        <summary class="flex min-h-16 cursor-pointer list-none items-center gap-3 px-4 py-2.5 -outline-offset-3 transition-colors duration-150 hover:bg-fond [&::-webkit-details-marker]:hidden">
            <span class="flex min-w-0 flex-1 flex-col">
                <span class="text-xl font-bold">{{ element.titre }}</span>
                <span v-if="element.avant" class="text-petit text-texte-secondaire wrap-anywhere">Entrée : {{ element.avant }}</span>
                <span v-if="element.photos.length > 0" class="text-petit text-texte-secondaire">{{ element.photos.length }} {{ element.photos.length > 1 ? 'photos' : 'photo' }}</span>
            </span>
            <strong class="rounded-lg px-2.5 py-1" :class="element.etat === 'good' ? 'bg-ajour-fond text-ajour' : 'bg-attention-fond'">{{ etatsElement[element.etat] }}</strong>
            <Icone nom="bas" class="transition-transform duration-200 group-open:rotate-180" />
        </summary>
        <div class="flex flex-col gap-4 border-t-2 border-bordure p-4">
            <Choix
                :model-value="element.etat"
                :legende="`État : ${element.titre}`"
                cacher-legende
                :colonnes="2"
                :options="Object.entries(etatsElement).map(([valeur, titre]) => ({ valeur: valeur as EtatElement, titre }))"
                @update:model-value="(etat) => { if (etat !== null) emit('etat', etat); }"
            />
            <label class="flex flex-col gap-2">
                <span class="font-bold">{{ element.autre ? 'De quoi s\'agit-il ?' : 'Remarque (facultatif)' }}</span>
                <textarea
                    :value="element.remarque"
                    :name="`remarque-${element.id}`"
                    rows="2"
                    maxlength="300"
                    class="w-full rounded-xl border-2 border-champ bg-white px-4 py-3 text-xl"
                    @input="emit('remarque', ($event.target as HTMLTextAreaElement).value)"
                ></textarea>
            </label>
            <ul v-if="element.photos.length > 0" class="grid grid-cols-2 gap-2.5">
                <li v-for="(photo, rang) in element.photos" :key="photo" class="flex min-w-0 flex-col">
                    <img :src="`${adressePhotos}/${photo}`" :alt="`${element.titre}, photo ${rang + 1}`" class="aspect-[4/3] w-full rounded-xl border-2 border-bordure bg-fond object-cover">
                    <button type="button" :disabled="retraits.has(photo)" class="min-h-12 rounded-xl font-bold text-retard underline underline-offset-4 disabled:opacity-60" @click="emit('retirer', photo)">Retirer<span class="sr-only"> la photo {{ rang + 1 }}</span></button>
                </li>
            </ul>
            <label v-if="props.element.photos.length < PHOTOS" class="flex min-h-16 cursor-pointer items-center justify-center gap-3 rounded-2xl border-2 border-texte bg-white px-4 text-xl font-bold hover:bg-fond has-focus-visible:outline-3 has-focus-visible:outline-offset-3 has-focus-visible:outline-caf">
                <Icone nom="photo" />
                <span>{{ envoiPhoto ? 'Envoi de la photo…' : 'Prendre une photo' }}</span>
                <input type="file" accept="image/jpeg,image/png" capture="environment" :name="`photo-${element.id}`" :disabled="envoiPhoto" class="sr-only" @change="choisirPhoto">
            </label>
        </div>
    </details>
</template>
