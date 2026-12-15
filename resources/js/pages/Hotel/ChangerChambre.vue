<script setup lang="ts">
// Maquette : V1ChangerChambre
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ChampDate from '@/components/hotel/ChampDate.vue';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Chambre } from '@/types/hotel';
import { saisie } from '@/utils/argent';

const props = defineProps<{ sejour: number; nom: string; personnes: number; aujourdhui: string; prochaine: { texte: string }; jour: number; chambre: Chambre | null; libres: Chambre[] }>();

const form = useForm({ chambre: null as string | null, loyer: '', date: '' });
const adresse = `/hotel/locataires/${props.sejour}`;
const nouvelle = computed(() => props.libres.find((c) => c.numero === form.chambre) ?? null);
watch(nouvelle, (c) => { form.loyer = c ? saisie(props.personnes === 2 ? (c.prix_deux_cents ?? c.prix_seul_cents) : c.prix_seul_cents) : ''; });
</script>

<template>
    <HotelLayout titre="Changer de chambre" formulaire>
        <LienRetour :href="adresse">{{ nom }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Changer de chambre</h1>
        <p class="text-xl">{{ nom }} · chambre {{ chambre?.numero }}</p>

        <p v-if="libres.length === 0" class="mt-5 rounded-2xl border-2 border-bordure bg-white p-5">Aucune chambre n'est libre.</p>
        <form v-else class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="form.put(`${adresse}/chambre`)">
            <Choix v-model="form.chambre" legende="Quelle chambre ?" :options="libres.map((c) => ({ valeur: c.numero, titre: `Chambre ${c.numero}`, pastille: c.numero, detail: `${c.zone} · ${c.equipement}` }))" :error="form.errors.chambre" />
            <template v-if="nouvelle">
                <div class="flex flex-col gap-2">
                    <ChampMontant v-model="form.loyer" label="Son loyer dans cette chambre" name="loyer" :error="form.errors.loyer" />
                    <p class="text-petit text-texte-secondaire">Prix proposé de la chambre. Vous pouvez le changer. Il compte à partir de la prochaine facture ({{ prochaine.texte }}).</p>
                </div>
                <ChampDate v-model="form.date" legende="Quand ?" propose="Aujourd'hui" :max="aujourdhui" :error="form.errors.date" />
                <p class="text-petit text-texte-secondaire">La date de facture (le {{ jour }}) et tout l'historique ne changent pas.</p>
                <Button type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Enregistrer</Button>
            </template>
        </form>
    </HotelLayout>
</template>
