<script setup lang="ts">
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import Header from '@/components/layout/Header.vue';
import Footer from '@/components/layout/Footer.vue';

// Titre et description viennent du serveur (prop partagée `meta`, source : app/Seo/Pages.php),
// rendus aussi dans le Blade. `title` ne sert qu'aux pages d'erreur, hors registre.
const props = withDefaults(
    defineProps<{
        // Titre de la page, sans le nom du site (ajouté automatiquement)
        title?: string;
    }>(),
    { title: '' },
);

const page = usePage();
const site = computed(() => page.props.site);
const meta = computed(() => page.props.meta);
const fullTitle = computed(() => (props.title ? `${props.title} — ${site.value.name}` : meta.value.title || site.value.name));
const fullDescription = computed(() => meta.value.description || site.value.description);
</script>

<template>
    <Head>
        <title>{{ fullTitle }}</title>
        <meta head-key="description" name="description" :content="fullDescription">
        <meta head-key="og:title" property="og:title" :content="fullTitle">
        <meta head-key="og:description" property="og:description" :content="fullDescription">
        <link v-if="meta.url" head-key="canonical" rel="canonical" :href="meta.url">
        <meta v-if="meta.url" head-key="og:url" property="og:url" :content="meta.url">
        <meta head-key="twitter:title" name="twitter:title" :content="fullTitle">
        <meta head-key="twitter:description" name="twitter:description" :content="fullDescription">
        <meta head-key="og:type" property="og:type" content="website">
    </Head>

    <div class="flex min-h-screen flex-col bg-white text-neutre-900">
        <a
            href="#contenu"
            class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-sm focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-neutre-900 focus:ring-2 focus:ring-primary-600"
        >Aller au contenu</a>
        <Header />
        <main id="contenu" class="flex-1">
            <slot />
        </main>
        <Footer />
    </div>
</template>
