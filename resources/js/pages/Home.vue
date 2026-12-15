<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';

// À ADAPTER : page d'accueil du projet (le squelette n'affiche qu'un contenu neutre)
const site = computed(() => usePage().props.site);
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-6xl px-4 py-24">
            <h1 class="text-4xl font-bold tracking-tight">{{ site.name }}</h1>
            <p v-if="site.description" class="mt-4 max-w-2xl text-lg text-neutre-700">{{ site.description }}</p>
            <Link href="/exemple" class="mt-8 inline-block rounded-sm bg-primary-600 px-5 py-2.5 font-semibold text-white transition-colors duration-150 hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2">
                Voir la page d'exemple
            </Link>
        </section>
    </PublicLayout>
</template>
