<script setup lang="ts">
// Maquettes : V1Sortir à V1Sortir3. Une date future note seulement un départ prévu.
import { computed, nextTick, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import CarteSortie from '@/components/hotel/CarteSortie.vue';
import ChoixCaution, { type ReponseCaution } from '@/components/hotel/ChoixCaution.vue';
import Button from '@/components/ui/Button.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import LigneValeur from '@/components/ui/LigneValeur.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { SortieEtatDesLieux } from '@/types/hotel';
import { euros } from '@/utils/argent';
import { lireMontant } from '@/utils/saisieMontant';

const props = defineProps<{
    sejour: number;
    nom: string;
    prenom: string;
    chambre: string | null;
    caution_cents: number | null;
    aujourdhui: string;
    prevu: string | null;
    etat_des_lieux: SortieEtatDesLieux | null;
    apercu: { date: string; futur: boolean; doit_cents: number; caf_cents: number; caf_retard_cents: number; a_rendre_cents: number; annulees: string[]; paye_avance_cents: number };
}>();

const DERNIERE = 3;
const adresse = `/hotel/locataires/${props.sejour}`;
const form = useForm<ReponseCaution & { date: string; rembourser: boolean | null }>({
    date: props.prevu ?? props.aujourdhui, caution: null, gardee: '', motif: '', comment: 'cash', rembourser: null,
});
const etape = ref(1);
const quand = ref<'aujourdhui' | 'autre' | null>(props.prevu === null ? 'aujourdhui' : 'autre');
const manque = ref<string | null>(null);
const titre = ref<HTMLElement | null>(null);

const actualiser = () => router.reload({ only: ['apercu'], preserveUrl: true, data: { date: form.date } });
watch(quand, (valeur) => { if (valeur === 'aujourdhui') form.date = props.aujourdhui; });
watch(() => form.date, (date) => { if (date) actualiser(); });

// La caution peut couvrir sa dette et, au choix du patron, ce que la CAF n'a pas versé à temps
const du = computed(() => props.apercu.doit_cents + props.apercu.caf_retard_cents);
const texteCaution = computed(() => {
    const cents = props.caution_cents ?? 0;
    switch (form.caution) {
        case 'returned': return `${euros(cents)} rendus`;
        case 'kept_for_debt': return `${euros(Math.min(cents, du.value))} gardés pour la dette`;
        case 'partially_kept': return `${euros(lireMontant(form.gardee) ?? 0)} gardés`;
        case 'plus_tard': return 'à régler plus tard';
        default: return 'aucune';
    }
});
const resteApres = computed(() => du.value - (form.caution === 'kept_for_debt' ? Math.min(props.caution_cents ?? 0, du.value) : 0));

function erreur(): string | null {
    if (etape.value === 1) {
        return form.date === '' ? 'Choisissez une date.' : null;
    }
    if (props.apercu.paye_avance_cents > 0 && form.rembourser === null) return 'Choisissez : rembourser ou garder le mois payé d’avance.';
    if (props.caution_cents === null) return null;
    if (form.caution === null) return 'Choisissez ce que devient la caution.';
    if (form.caution === 'partially_kept') {
        const gardee = lireMontant(form.gardee);
        if (!gardee || gardee > props.caution_cents) return `Écrivez combien vous gardez, ${euros(props.caution_cents)} au plus.`;
        if (form.motif.trim() === '') return 'Dites pourquoi vous gardez une partie de la caution.';
    }

    return null;
}

async function aller(vers: number): Promise<void> {
    manque.value = vers > etape.value ? erreur() : null;
    if (manque.value !== null) return;
    etape.value = vers;
    await nextTick();
    titre.value?.focus();
    window.scrollTo(0, 0);
}

function valider(): void {
    if (etape.value < DERNIERE && !(etape.value === 1 && props.apercu.futur)) {
        void aller(etape.value + 1);

        return;
    }
    form.post(`${adresse}/sortir`, {
        onError: (erreurs) => { etape.value = 'date' in erreurs ? 1 : 2; actualiser(); },
        onSuccess: (page) => { if (page.component === 'Hotel/Sortir') actualiser(); },
    });
}
</script>

<template>
    <HotelLayout titre="Faire sortir" formulaire>
        <LienRetour :href="adresse">Annuler</LienRetour>
        <form novalidate @submit.prevent="valider">
            <p class="text-petit font-bold">Faire sortir · étape {{ etape }} sur {{ DERNIERE }}</p>
            <div class="mb-5 mt-1.5 h-2.5 overflow-hidden rounded-full bg-bordure" aria-hidden="true"><div class="h-full bg-anthracite transition-[width] duration-200" :style="{ width: `${(etape / DERNIERE) * 100}%` }"></div></div>
            <p class="mb-4 flex items-center gap-3 text-xl font-bold"><span class="flex min-h-12 min-w-12 items-center justify-center rounded-xl bg-texte px-1.5 text-white"><span class="sr-only">Chambre </span>{{ chambre }}</span>{{ nom }}</p>

            <div class="flex flex-col gap-6">
                <template v-if="etape === 1">
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">{{ prenom }} part quand ?</h1>
                    <CarteSortie v-if="etat_des_lieux && !apercu.futur" :sejour="sejour" :sortie="etat_des_lieux" />
                    <Choix v-model="quand" legende="Date de départ" cacher-legende :options="[{ valeur: 'aujourdhui', titre: 'Aujourd\'hui' }, { valeur: 'autre', titre: 'Une autre date' }]" />
                    <label v-if="quand === 'autre'" class="flex flex-col gap-2">
                        <span class="text-xl font-bold">Date de départ</span>
                        <input v-model="form.date" type="date" name="date" class="min-h-15 w-full rounded-xl border-2 border-champ bg-white px-4 text-xl">
                        <span v-if="form.errors.date" role="alert" class="font-bold text-retard">{{ form.errors.date }}</span>
                    </label>
                    <p v-if="apercu.futur" class="rounded-2xl bg-attention-fond p-4">{{ prenom }} garde sa chambre jusqu'au <strong>{{ apercu.date }}</strong>. Une alerte vous préviendra la veille, et vous ferez la sortie ce jour-là.</p>
                </template>

                <template v-else-if="etape === 2">
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">L'argent</h1>
                    <div v-if="apercu.doit_cents > 0" class="flex flex-col gap-3">
                        <p class="rounded-2xl bg-retard px-4 py-3.5 text-white">{{ prenom }} doit encore <strong class="block text-2xl">{{ euros(apercu.doit_cents) }}</strong></p>
                        <LienBouton :href="`/hotel/encaisser?locataire=${sejour}`" icone="argent">{{ prenom }} paie maintenant</LienBouton>
                    </div>
                    <p v-else class="rounded-2xl bg-ajour-fond px-4 py-3.5 text-2xl font-bold text-ajour">{{ du > 0 ? `${prenom} a payé sa part` : 'Rien à payer' }}</p>
                    <div v-if="apercu.caf_cents + apercu.caf_retard_cents > 0" class="flex flex-col gap-2 rounded-2xl bg-info-fond p-4 text-info">
                        <p v-if="apercu.caf_retard_cents > 0">La CAF est en retard de <strong>{{ euros(apercu.caf_retard_cents) }}</strong>.</p>
                        <p v-if="apercu.caf_cents > 0"><strong>{{ euros(apercu.caf_cents) }}</strong> sont encore attendus de la CAF.</p>
                        <p>Vous pourrez noter ce versement après son départ. Pour attendre avant de rendre la caution, choisissez « Décider plus tard ».</p>
                    </div>
                    <p v-if="apercu.annulees.length > 0">{{ apercu.annulees.length > 1 ? 'Les factures' : 'La facture' }} {{ apercu.annulees.join(', ') }}, pour après son départ, {{ apercu.annulees.length > 1 ? 'seront annulées' : 'sera annulée' }}.</p>
                    <p v-if="apercu.a_rendre_cents > 0" class="rounded-2xl bg-attention-fond p-4">{{ prenom }} a <strong>{{ euros(apercu.a_rendre_cents) }}</strong> en trop. Après la sortie, sa fiche vous demandera de les rendre.</p>
                    <Choix v-if="apercu.paye_avance_cents > 0" v-model="form.rembourser" :legende="`Un mois pas commencé est déjà payé : ${euros(apercu.paye_avance_cents)}`" :options="[{ valeur: true, titre: 'Le rembourser' }, { valeur: false, titre: 'Le garder' }]" />
                    <ChoixCaution v-if="caution_cents !== null" :reponse="form" :cents="caution_cents" :doit="du" :caf="apercu.caf_retard_cents" plus-tard :erreurs="form.errors" />
                    <p v-else>Aucune caution à régler.</p>
                    <Choix v-if="form.rembourser && (form.caution === null || form.caution === 'plus_tard' || form.caution === 'kept_for_debt')" v-model="form.comment" legende="Remboursé comment ?" :colonnes="2" :options="[{ valeur: 'cash', titre: 'Espèces' }, { valeur: 'transfer', titre: 'Virement' }]" />
                </template>

                <template v-else>
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">{{ prenom }} sort de la chambre {{ chambre }} ?</h1>
                    <div class="flex flex-col gap-2.5 rounded-2xl border-2 border-bordure bg-white p-4">
                        <LigneValeur nom="Départ">{{ apercu.date }}</LigneValeur>
                        <LigneValeur nom="Reste à payer">{{ euros(resteApres) }}</LigneValeur>
                        <LigneValeur nom="Caution">{{ texteCaution }}</LigneValeur>
                        <LigneValeur v-if="apercu.paye_avance_cents > 0" nom="Mois payé d'avance">{{ form.rembourser ? `${euros(apercu.paye_avance_cents)} remboursés` : 'gardé' }}</LigneValeur>
                        <LigneValeur :nom="`Chambre ${chambre}`">sera libre</LigneValeur>
                    </div>
                    <p v-if="resteApres > 0" class="rounded-2xl bg-attention-fond p-4">{{ prenom }} partira en devant encore <strong>{{ euros(resteApres) }}</strong><template v-if="form.caution === 'kept_for_debt'"> : la caution ne suffit pas</template>. Vous pourrez toujours encaisser cette somme depuis sa fiche.</p>
                </template>

                <p v-if="manque" role="alert" class="font-bold text-retard">{{ manque }}</p>
                <div class="flex flex-wrap gap-3" :class="etape === DERNIERE ? 'flex-col-reverse' : ''">
                    <Button v-if="etape > 1" variant="secondary" size="lg" @click="aller(etape - 1)"><template #icone><Icone nom="retour" /></template>Retour</Button>
                    <Button type="submit" size="lg" class="flex-1" :variant="etape === DERNIERE ? 'danger' : 'primary'" :loading="form.processing">
                        <template v-if="etape === DERNIERE" #icone><Icone nom="sortir" /></template>
                        {{ etape === DERNIERE ? `Oui, ${prenom} sort` : apercu.futur && etape === 1 ? 'Noter ce départ' : 'Suivant' }}
                    </Button>
                </div>
            </div>
        </form>
    </HotelLayout>
</template>
