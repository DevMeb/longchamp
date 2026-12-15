<script setup lang="ts">
import AppLayout, { type LienMenu } from '@/layouts/AppLayout.vue';

defineProps<{ titre: string; formulaire?: boolean }>();

const liens: LienMenu[] = [
    { href: '/hotel', texte: 'Accueil', icone: 'accueil' },
    { href: '/hotel/factures', texte: 'Factures', icone: 'facture' },
    { href: '/hotel/locataires', texte: 'Locataires', icone: 'locataire' },
    { href: '/hotel/chambres', texte: 'Chambres', icone: 'chambre' },
];
</script>

<template>
    <AppLayout :titre="titre" activite="Hôtel" :liens="liens" :formulaire="formulaire">
        <slot />
    </AppLayout>
</template>
