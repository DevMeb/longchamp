<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';
</script>

<template>
    <PublicLayout title="Page introuvable">
        <section class="mx-auto max-w-6xl px-4 py-24">
            <p class="text-6xl font-bold text-primary-700">404</p>
            <h1 class="mt-4 text-2xl font-semibold">Page introuvable</h1>
            <p class="mt-2 text-neutre-700">Cette page n'existe pas ou a été déplacée.</p>
            <Link href="/" class="mt-8 inline-block rounded-sm bg-primary-600 px-5 py-2.5 font-semibold text-white transition-colors duration-150 hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2">
                Retour à l'accueil
            </Link>
        </section>
    </PublicLayout>
</template>
