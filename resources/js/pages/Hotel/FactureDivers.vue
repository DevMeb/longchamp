<script setup lang="ts">
// Demande du 30/12/2026 : facturer ce qui est perdu ou abîmé, avec les mots de l'état des lieux.
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ChampDate from '@/components/hotel/ChampDate.vue';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Icone from '@/components/ui/Icone.vue';
import Input from '@/components/ui/Input.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import LigneValeur from '@/components/ui/LigneValeur.vue';
import Quantite from '@/components/ui/Quantite.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import { euros, saisie } from '@/utils/argent';
import { reduirePhoto } from '@/utils/photo';
import { lireMontant } from '@/utils/saisieMontant';

interface Option { code: string; titre: string; maximum: number; entree: string | null; prix_cents: number | null; sortie: { texte: string; quantite: number; facturer: boolean; facture: string | null; titre: string } | null }

const props = defineProps<{ sejour: number; nom: string; options: Option[]; photos_sortie: number; photos_max: number; cle: string; aujourdhui: string }>();

const adresse = `/hotel/locataires/${props.sejour}`;
const lignes = reactive(props.options.map((option) => ({
    option,
    // Constaté à la sortie : déjà coché, sauf l'usure. Le patron décoche ce qu'il ne facture pas
    coche: option.sortie?.facturer ?? false,
    quantite: Math.min(option.sortie?.quantite ?? 1, option.maximum),
    montant: saisie(option.prix_cents),
    libelle: option.code === 'other' && option.sortie && option.sortie.titre !== option.titre ? option.sortie.titre : '',
})));
const depuisSortie = props.options.some((option) => option.sortie !== null);
const cochees = computed(() => lignes.filter((l) => l.coche));
const total = computed(() => cochees.value.reduce((somme, l) => somme + (lireMontant(l.montant) ?? 0) * l.quantite, 0));

const form = useForm({
    cle: props.cle,
    lignes: [] as { code: string; quantite: number; montant: string; libelle: string }[],
    remarque: '',
    date: '',
    photos_sortie: props.photos_sortie > 0,
    photos: [] as File[],
});
const erreurs = computed(() => form.errors as Record<string, string | undefined>);
const erreurDe = (ligne: (typeof lignes)[number], champ: string): string | undefined => erreurs.value[`lignes.${cochees.value.indexOf(ligne)}.${champ}`];
const erreurPhotos = computed(() => Object.entries(erreurs.value).find(([champ]) => champ.startsWith('photos'))?.[1]);

const apercus = ref<string[]>([]);
const reduction = ref(false);
async function ajouterPhoto(evenement: Event): Promise<void> {
    const champ = evenement.target as HTMLInputElement;
    const fichier = champ.files?.[0];
    // Vidé : reprendre la même photo doit marcher aussi
    champ.value = '';
    if (!fichier || form.photos.length >= props.photos_max) return;
    reduction.value = true;
    const photo = await reduirePhoto(fichier, `photo-${form.photos.length + 1}.jpg`, 1600);
    reduction.value = false;
    form.photos.push(photo);
    apercus.value.push(URL.createObjectURL(photo));
}
function retirerPhoto(rang: number): void {
    form.photos.splice(rang, 1);
    apercus.value.splice(rang, 1).forEach((adressePhoto) => URL.revokeObjectURL(adressePhoto));
}
onBeforeUnmount(() => apercus.value.forEach((adressePhoto) => URL.revokeObjectURL(adressePhoto)));

function enregistrer(): void {
    form.lignes = cochees.value.map((l) => ({ code: l.option.code, quantite: l.quantite, montant: l.montant, libelle: l.libelle }));
    form.post(`${adresse}/facture-divers`);
}
</script>

<template>
    <HotelLayout titre="Facture divers" formulaire>
        <LienRetour :href="adresse">{{ nom }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Facturer une perte ou un dégât</h1>
        <p class="text-texte-secondaire">{{ depuisSortie ? 'L\'état des lieux de sortie a déjà coché ce qui manque ou est abîmé. Décochez l\'usure normale, puis écrivez les montants.' : 'Touchez ce que vous facturez, puis écrivez ce que ça vous coûte vraiment.' }}</p>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="enregistrer">
            <fieldset class="flex min-w-0 flex-col gap-2.5">
                <legend class="sr-only">Que facturez-vous ?</legend>
                <div v-for="ligne in lignes" :key="ligne.option.code" class="rounded-2xl border-2 bg-white" :class="ligne.coche ? 'border-anthracite' : 'border-bordure'">
                    <label class="flex min-h-16 cursor-pointer items-center gap-3 px-4 py-2.5">
                        <input v-model="ligne.coche" type="checkbox" :name="ligne.option.code" class="size-7 flex-none accent-anthracite">
                        <span class="flex min-w-0 flex-col"><strong class="text-xl">{{ ligne.option.titre }}</strong><span v-if="ligne.option.entree" class="text-petit text-texte-secondaire wrap-anywhere">À l'entrée : {{ ligne.option.entree }}</span><span v-if="ligne.option.sortie" class="text-petit font-bold wrap-anywhere">À la sortie : {{ ligne.option.sortie.texte }}{{ ligne.option.sortie.facture ? ` (déjà facturé : ${ligne.option.sortie.facture})` : ligne.option.sortie.facturer ? '' : ' (usure)' }}</span></span>
                    </label>
                    <div v-if="ligne.coche" class="flex flex-col gap-4 border-t-2 border-bordure p-4">
                        <Input v-if="ligne.option.code === 'other'" v-model="ligne.libelle" label="Quoi ?" name="libelle" maxlength="100" autocomplete="off" :error="erreurDe(ligne, 'libelle')" />
                        <Quantite v-if="ligne.option.maximum > 1" v-model="ligne.quantite" label="Combien ?" :min="1" :max="ligne.option.maximum" />
                        <ChampMontant v-model="ligne.montant" :label="ligne.option.maximum > 1 ? 'Prix pour un' : 'Montant'" :name="`montant-${ligne.option.code}`" :error="erreurDe(ligne, 'montant')" />
                        <p v-if="ligne.option.prix_cents !== null" class="text-petit text-texte-secondaire">Dernier prix facturé : {{ euros(ligne.option.prix_cents) }}.</p>
                    </div>
                </div>
            </fieldset>

            <label class="flex flex-col gap-2">
                <span class="text-xl font-bold">Remarque (facultatif)</span>
                <textarea v-model="form.remarque" name="remarque" rows="2" maxlength="300" class="w-full rounded-xl border-2 border-champ bg-white px-4 py-3 text-xl"></textarea>
                <span class="text-petit text-texte-secondaire">Écrite sur la facture. Par exemple : matelas brûlé, à remplacer.</span>
            </label>

            <section aria-labelledby="photos" class="flex flex-col gap-3">
                <h2 id="photos" class="text-xl font-bold">Photos du dégât (facultatif)</h2>
                <p class="text-petit text-texte-secondaire">Jointes à la facture, elles servent de preuve.</p>
                <label v-if="photos_sortie > 0" class="flex min-h-14 cursor-pointer items-center gap-3"><input v-model="form.photos_sortie" type="checkbox" name="photos_sortie" class="size-7 flex-none accent-anthracite"><span>Joindre les photos prises à la sortie pour ce que vous facturez</span></label>
                <ul v-if="apercus.length > 0" class="grid grid-cols-2 gap-2.5">
                    <li v-for="(apercu, rang) in apercus" :key="apercu" class="flex min-w-0 flex-col">
                        <img :src="apercu" :alt="`Photo ${rang + 1}`" class="aspect-[4/3] w-full rounded-xl border-2 border-bordure bg-fond object-cover">
                        <button type="button" class="min-h-12 rounded-xl font-bold text-retard underline underline-offset-4" @click="retirerPhoto(rang)">Retirer<span class="sr-only"> la photo {{ rang + 1 }}</span></button>
                    </li>
                </ul>
                <label v-if="form.photos.length < photos_max" class="flex min-h-16 cursor-pointer items-center justify-center gap-3 rounded-2xl border-2 border-texte bg-white px-4 text-xl font-bold hover:bg-fond has-focus-visible:outline-3 has-focus-visible:outline-offset-3 has-focus-visible:outline-caf">
                    <Icone nom="photo" /><span>{{ reduction ? 'Un instant…' : 'Prendre une photo' }}</span>
                    <input type="file" accept="image/jpeg,image/png" capture="environment" name="photo" :disabled="reduction" class="sr-only" @change="ajouterPhoto">
                </label>
                <p v-if="erreurPhotos" role="alert" class="font-bold text-retard">{{ erreurPhotos }}</p>
            </section>

            <ChampDate v-model="form.date" legende="À payer quand ?" propose="Aujourd'hui" :min="aujourdhui" :error="form.errors.date" />

            <div class="rounded-2xl border-3 border-anthracite bg-white p-4 text-2xl"><LigneValeur nom="Total">{{ euros(total) }}</LigneValeur></div>
            <p v-if="form.errors.lignes" role="alert" class="font-bold text-retard">{{ form.errors.lignes }}</p>
            <Button type="submit" size="lg" :loading="form.processing" :disabled="cochees.length === 0 || reduction"><template #icone><Icone nom="facture" /></template>Faire la facture</Button>
        </form>
    </HotelLayout>
</template>
