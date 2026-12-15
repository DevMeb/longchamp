<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Icone from '@/components/ui/Icone.vue';

defineProps<{ href: string }>();
</script>

<template>
    <Link :href="href" class="-mt-2 inline-flex min-h-12 items-center gap-2 rounded-xl font-bold text-anthracite">
        <Icone nom="retour" :taille="24" />
        <span class="sr-only">Retour : </span><slot />
    </Link>
</template>
