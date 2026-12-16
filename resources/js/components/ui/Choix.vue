<script setup lang="ts" generic="T extends string | number | boolean">
// Grandes touches à choix unique (maquettes) : une vraie liste de boutons radio, utilisable au clavier.
import { useId } from 'vue';

export interface Option<V> {
    valeur: V;
    titre: string;
    detail?: string;
    /** Pastille à gauche : numéro de chambre, nombre de personnes */
    pastille?: string;
}

withDefaults(defineProps<{ legende: string; options: Option<T>[]; colonnes?: 1 | 2 | 4; ton?: 'anthracite' | 'caf'; cacherLegende?: boolean; error?: string | null }>(), {
    colonnes: 1,
    ton: 'anthracite',
    cacherLegende: false,
    error: null,
});
const choix = defineModel<T | null>({ required: true });
const nom = useId();

// Deux colonnes seulement si chacune a la place de son texte, même agrandi
const grilles = { 1: 'grid-cols-1', 2: 'grid-cols-[repeat(auto-fit,minmax(min(100%,9rem),1fr))]', 4: 'grid-cols-4' };
</script>

<template>
    <fieldset class="min-w-0">
        <legend :class="cacherLegende ? 'sr-only' : 'mb-2.5 text-xl font-bold'">{{ legende }}</legend>
        <div class="grid gap-2.5" :class="grilles[colonnes]">
            <label
                v-for="option in options"
                :key="String(option.valeur)"
                class="flex min-h-16 min-w-0 cursor-pointer items-center gap-3 rounded-2xl border-3 px-4 py-2.5 transition-colors duration-150 has-focus-visible:outline-3 has-focus-visible:outline-offset-3 has-focus-visible:outline-caf"
                :class="[
                    choix === option.valeur ? (ton === 'caf' ? 'border-caf bg-caf text-white' : 'border-anthracite bg-anthracite text-white') : 'border-champ bg-white hover:bg-fond',
                    colonnes === 4 ? 'flex-col justify-center gap-0.5 px-1 text-center' : '',
                ]"
            >
                <input v-model="choix" type="radio" :name="nom" :value="option.valeur" class="sr-only">
                <span v-if="option.pastille" class="flex-none text-2xl font-bold" :class="colonnes === 4 ? '' : 'min-w-8'">{{ option.pastille }}</span>
                <span class="flex min-w-0 flex-col" :class="colonnes === 4 ? 'w-full overflow-hidden' : ''">
                    <span class="font-bold" :class="colonnes === 4 ? 'w-full truncate text-[0.9375rem]' : 'text-xl'">{{ option.titre }}</span>
                    <span v-if="option.detail" class="text-petit">{{ option.detail }}</span>
                </span>
            </label>
        </div>
        <p v-if="error" role="alert" class="mt-2 font-bold text-retard">{{ error }}</p>
    </fieldset>
</template>
