<script setup lang="ts">
// Maquette : V1Encaisser
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import ChampDate from '@/components/hotel/ChampDate.vue';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneLocataire } from '@/types/hotel';
import { euros, saisie } from '@/utils/argent';
import { lireMontant } from '@/utils/saisieMontant';

interface FactureAPayer { id: number; titre: string; numero: string; a_payer_cents: number }

const props = defineProps<{ locataires: (LigneLocataire & { prenom: string; factures: FactureAPayer[] })[]; choisi: number | null; facture: number | null; cle: string; aujourdhui: string }>();

const qui = ref<number | null>(props.choisi);
const locataire = computed(() => props.locataires.find((l) => l.id === qui.value) ?? null);
const form = useForm({ qui: 'tenant', montant: '', comment: 'cash' as 'cash' | 'transfer' | null, date: '', facture: props.facture, cle: props.cle });

// La plus ancienne d'abord, sauf si le locataire dit laquelle il paie. Une seule facture : rien à demander
const factures = computed(() => locataire.value?.factures ?? []);
const facture = computed(() => factures.value.find((f) => f.id === form.facture) ?? null);
const plusAnciennes = computed(() => (facture.value === null ? [] : factures.value.slice(0, factures.value.indexOf(facture.value))));
watch(locataire, () => { if (facture.value === null) form.facture = null; }, { immediate: true });
watch([locataire, facture], ([l, f]) => {
    const cents = f?.a_payer_cents ?? l?.a_payer_cents ?? 0;
    form.montant = cents > 0 ? saisie(cents) : '';
}, { immediate: true });
const choix = computed(() => [
    { valeur: 0, titre: 'La plus ancienne d\'abord' },
    ...factures.value.map((f) => ({ valeur: f.id, titre: f.titre, detail: `${f.numero} · ${euros(f.a_payer_cents)}` })),
]);

// Ce qui manque encore de la CAF, en retard ou non : jamais proposé au locataire
const partCaf = computed(() => (locataire.value?.caf_cents ?? 0) + (locataire.value?.caf_retard_cents ?? 0));
const avance = computed(() => {
    const cents = lireMontant(form.montant);

    return locataire.value && cents !== null ? Math.max(0, cents - locataire.value.a_payer_cents - partCaf.value) : 0;
});
const pourLaCaf = computed(() => {
    const cents = lireMontant(form.montant);

    return locataire.value && cents !== null ? Math.min(partCaf.value, Math.max(0, cents - locataire.value.a_payer_cents)) : 0;
});
</script>

<template>
    <HotelLayout titre="Encaisser" formulaire>
        <LienRetour :href="choisi ? `/hotel/locataires/${choisi}` : '/hotel'">Retour</LienRetour>
        <h1 class="font-titre text-titre font-bold">Encaisser</h1>

        <form class="mt-5 flex flex-col gap-7" novalidate @submit.prevent="form.post(`/hotel/locataires/${qui}/paiements`)">
            <p v-if="choisi && locataire" class="rounded-2xl border-2 border-bordure bg-white p-4 text-xl"><strong>{{ locataire.nom }}</strong> · {{ locataire.parti ? 'parti' : `chambre ${locataire.chambre}${locataire.reserve ? ', réservée' : ''}` }}</p>
            <div v-else class="flex flex-col gap-2">
                <Choix v-model="qui" legende="Qui paie ? Touchez sa chambre" :colonnes="4" :options="locataires.map((l) => ({ valeur: l.id, titre: l.prenom, pastille: l.chambre ?? '–' }))" />
                <Link href="/hotel/locataires?partis=1" class="flex min-h-12 items-center rounded-xl font-bold underline underline-offset-4">Un locataire parti ? Le chercher ici</Link>
            </div>

            <template v-if="locataire">
                <div v-if="factures.length > 1" class="flex flex-col gap-2.5">
                    <Choix :model-value="form.facture ?? 0" legende="Pour quelle facture ?" :options="choix" :error="form.errors.facture" @update:model-value="form.facture = $event === 0 ? null : $event" />
                    <p v-if="facture === null" class="text-petit text-texte-secondaire">Choisissez une facture seulement si {{ locataire.prenom }} ou son tuteur dit laquelle il paie.</p>
                    <p v-if="plusAnciennes.length > 0" role="status" class="rounded-2xl bg-attention-fond p-4"><template v-for="f in plusAnciennes" :key="f.id"><strong>{{ f.titre }}</strong> restera à payer : {{ euros(f.a_payer_cents) }}.<br></template></p>
                </div>

                <div class="flex flex-col gap-2">
                    <ChampMontant v-model="form.montant" label="Combien ?" name="montant" :error="form.errors.montant" />
                    <p>
                        <template v-if="locataire.a_payer_cents > 0">{{ locataire.prenom }} doit {{ euros(locataire.a_payer_cents) }}. <template v-if="facture">Ce qui dépasse la facture choisie va sur la plus ancienne.</template><template v-else>Le paiement va sur sa facture la plus ancienne.</template></template>
                        <template v-else-if="locataire.caf_retard_cents > 0">{{ locataire.prenom }} a payé sa part. C'est la CAF qui est en retard de {{ euros(locataire.caf_retard_cents) }}.</template>
                        <template v-else>{{ locataire.prenom }} est à jour.</template>
                    </p>
                    <p v-if="pourLaCaf > 0" role="status" class="rounded-2xl bg-info-fond p-4 text-info">C'est plus que sa part : <strong>{{ euros(pourLaCaf) }}</strong> paieront ce qu'on attend de la CAF.</p>
                    <p v-if="avance > 0" role="status" class="rounded-2xl bg-attention-fond p-4"><strong>{{ euros(avance) }} seront une avance</strong>, déduite de ses prochaines factures.</p>
                </div>

                <Choix v-model="form.comment" legende="Comment ?" :colonnes="2" :options="[{ valeur: 'cash', titre: 'Espèces' }, { valeur: 'transfer', titre: 'Virement' }]" :error="form.errors.comment" />

                <ChampDate v-model="form.date" legende="Reçu quand ?" propose="Aujourd'hui" :max="aujourdhui" :error="form.errors.date" />

                <Button type="submit" size="lg" :loading="form.processing">
                    <template #icone><Icone nom="coche" /></template>
                    Enregistrer
                </Button>
            </template>
        </form>
    </HotelLayout>
</template>
