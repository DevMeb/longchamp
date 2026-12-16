<script setup lang="ts">
// Maquette : V1VersementCAF
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ChampDate from '@/components/hotel/ChampDate.vue';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneLocataire } from '@/types/hotel';
import { euros, saisie } from '@/utils/argent';

const props = defineProps<{ locataires: (LigneLocataire & { habituel_cents: number | null; en_cours: boolean })[]; choisi: number | null; cle: string; aujourdhui: string }>();

const qui = ref<number | null>(props.choisi);
const locataire = computed(() => props.locataires.find((l) => l.id === qui.value) ?? null);
const form = useForm({ qui: 'caf', montant: '', date: '', cle: props.cle });
watch(locataire, (l) => { form.montant = saisie(l?.habituel_cents ?? null); }, { immediate: true });

function detail(l: (typeof props.locataires)[number]): string {
    if (l.habituel_cents !== null) {
        return `D'habitude ${euros(l.habituel_cents)}`;
    }

    return l.en_cours ? 'Dossier CAF en cours' : 'Premier versement';
}
</script>

<template>
    <HotelLayout titre="La CAF a payé" formulaire>
        <LienRetour :href="choisi ? `/hotel/locataires/${choisi}` : '/hotel'">Retour</LienRetour>
        <h1 class="font-titre text-titre font-bold">La CAF a payé</h1>

        <p v-if="locataires.length === 0" class="mt-5 rounded-2xl border-2 border-bordure bg-white p-5">Aucun locataire n'a la CAF versée à l'hôtel. Ça se règle sur sa fiche : Modifier, puis Sa situation CAF.</p>
        <form v-else class="mt-5 flex flex-col gap-7" novalidate @submit.prevent="form.post(`/hotel/locataires/${qui}/paiements`)">
            <Choix v-model="qui" legende="Pour qui ?" ton="caf" :options="locataires.map((l) => ({ valeur: l.id, titre: l.nom, pastille: l.chambre ?? '–', detail: detail(l) }))" />

            <template v-if="locataire">
                <div class="flex flex-col gap-2">
                    <ChampMontant v-model="form.montant" label="Combien ?" name="montant" :error="form.errors.montant" />
                    <p>Le montant peut changer d'un mois à l'autre : tapez ce que la CAF a vraiment versé. L'appli le répartit toute seule.</p>
                </div>
                <ChampDate v-model="form.date" legende="Reçu quand, sur le compte ?" propose="Aujourd'hui" :max="aujourdhui" :error="form.errors.date" />
                <Button type="submit" size="lg" :loading="form.processing">
                    <template #icone><Icone nom="coche" /></template>
                    Enregistrer
                </Button>
            </template>
        </form>
    </HotelLayout>
</template>
