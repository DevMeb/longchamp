<script setup lang="ts">
// Régler une caution : à la sortie, ou plus tard depuis la fiche
import { computed, toRef } from 'vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Choix, { type Option } from '@/components/ui/Choix.vue';
import Input from '@/components/ui/Input.vue';
import { euros } from '@/utils/argent';

export interface ReponseCaution {
    caution: 'returned' | 'kept_for_debt' | 'partially_kept' | 'plus_tard' | null;
    gardee: string;
    motif: string;
    comment: 'cash' | 'transfer' | null;
}

const props = defineProps<{ cents: number; doit: number; caf?: number; plusTard?: boolean; erreurs: Partial<Record<string, string>>; reponse: ReponseCaution }>();
// Le formulaire de l'écran (useForm, réactif) : les choix s'y écrivent directement
const reponse = toRef(props, 'reponse');

const options = computed(() => {
    const gardee = Math.min(props.cents, props.doit);
    const dontCaf = props.caf ? `, dont ${euros(props.caf)} que la CAF n'a pas versés` : '';
    const liste: Option<NonNullable<ReponseCaution['caution']>>[] = [{ valeur: 'returned', titre: `La rendre (${euros(props.cents)})` }];
    if (gardee > 0) {
        liste.push({ valeur: 'kept_for_debt', titre: 'La garder pour ce qui est dû', detail: `${euros(gardee)} gardés${gardee < props.cents ? `, ${euros(props.cents - gardee)} rendus` : ''}. ${props.doit > gardee ? `Il restera ${euros(props.doit - gardee)} à payer : la caution ne suffit pas.` : `Dû : ${euros(props.doit)}${dontCaf}.`}` });
    }
    liste.push({ valeur: 'partially_kept', titre: 'En garder une partie (dégâts)' });
    if (props.plusTard) {
        liste.push({ valeur: 'plus_tard', titre: 'Décider plus tard', detail: 'Une alerte vous le rappellera' });
    }

    return liste;
});
const rend = computed(() => reponse.value.caution === 'returned' || reponse.value.caution === 'partially_kept' || (reponse.value.caution === 'kept_for_debt' && props.doit < props.cents));
</script>

<template>
    <div class="flex flex-col gap-5">
        <Choix v-model="reponse.caution" :legende="`Sa caution : ${euros(cents)}`" :options="options" :error="erreurs.caution" />
        <template v-if="reponse.caution === 'partially_kept'">
            <ChampMontant v-model="reponse.gardee" label="Combien gardez-vous ?" name="gardee" :error="erreurs.gardee" />
            <Input v-model="reponse.motif" label="Pourquoi ?" name="motif" maxlength="200" :error="erreurs.motif" />
        </template>
        <Choix v-if="rend" v-model="reponse.comment" legende="Argent rendu comment ?" :colonnes="2" :options="[{ valeur: 'cash', titre: 'Espèces' }, { valeur: 'transfer', titre: 'Virement' }]" :error="erreurs.comment" />
    </div>
</template>
