<script setup lang="ts">
// Lien présenté comme un bouton (même charte que Button). `externe` : document ouvert dans un nouvel onglet.
import { Link } from '@inertiajs/vue3';
import Icone from '@/components/ui/Icone.vue';
import type { NomIcone } from '@/components/ui/icones';

withDefaults(defineProps<{ href: string; variante?: 'principal' | 'secondaire' | 'caf'; icone?: NomIcone | null; externe?: boolean }>(), {
    variante: 'secondaire',
    icone: null,
    externe: false,
});

const variantes = {
    principal: 'bg-anthracite text-white hover:bg-anthracite-fonce',
    secondaire: 'border-2 border-texte bg-white text-texte hover:bg-fond',
    caf: 'border-2 border-caf bg-white text-caf hover:bg-info-fond',
};
</script>

<template>
    <component
        :is="externe ? 'a' : Link"
        :href="href"
        :target="externe ? '_blank' : undefined"
        :rel="externe ? 'noopener' : undefined"
        class="flex min-h-16 items-center justify-center gap-3 rounded-2xl px-4 text-center text-xl font-bold transition-colors duration-200"
        :class="variantes[variante]"
    >
        <Icone v-if="icone" :nom="icone" />
        <span><slot /></span>
    </component>
</template>
