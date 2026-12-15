<script setup lang="ts">
// « Aujourd'hui » ou « Prochaine facture », sinon une autre date. Vide = choix proposé (le serveur décide).
import { ref, watch } from 'vue';
import Choix from '@/components/ui/Choix.vue';

const props = defineProps<{ legende: string; propose: string; min?: string; max?: string; error?: string | null }>();
const date = defineModel<string>({ required: true });

const choix = ref<'propose' | 'autre' | null>(date.value === '' ? 'propose' : 'autre');
watch(choix, (valeur) => {
    if (valeur === 'propose') {
        date.value = '';
    }
});
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <Choix v-model="choix" :legende="props.legende" :options="[{ valeur: 'propose', titre: propose }, { valeur: 'autre', titre: 'Une autre date' }]" />
        <label v-if="choix === 'autre'" class="flex flex-col gap-2">
            <span class="font-bold">Quelle date ?</span>
            <input v-model="date" type="date" :min="min" :max="max" class="min-h-15 w-full rounded-xl border-2 border-champ bg-white px-4 text-xl">
        </label>
        <p v-if="error" role="alert" class="font-bold text-retard">{{ error }}</p>
    </div>
</template>
