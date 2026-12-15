<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const siteName = computed(() => page.props.site?.name);
const credit = computed(() => page.props.site?.credit);
const company = computed(() => page.props.company);
const phoneHref = computed(() => `tel:${(company.value.phone ?? '').replace(/[^\d+]/g, '')}`);

const linkClass = 'rounded-sm underline-offset-2 transition-colors duration-150 hover:text-neutre-900 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2';

const links = [
    { href: '/contact', label: 'Contact' },
    { href: '/mentions-legales', label: 'Mentions légales' },
    { href: '/confidentialite', label: 'Politique de confidentialité' },
];
</script>

<template>
    <footer class="border-t border-neutre-200 bg-neutre-50 text-sm text-neutre-700">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:grid-cols-2">
            <div>
                <p class="font-semibold text-neutre-900">{{ siteName }}</p>
                <ul class="mt-3 space-y-1">
                    <li v-if="company.email"><a :href="`mailto:${company.email}`" :class="linkClass">{{ company.email }}</a></li>
                    <li v-if="company.phone"><a :href="phoneHref" :class="linkClass">{{ company.phone }}</a></li>
                </ul>
            </div>
            <nav aria-label="Navigation de pied de page" class="sm:justify-self-end">
                <ul class="space-y-2">
                    <li v-for="link in links" :key="link.href">
                        <Link :href="link.href" :class="linkClass">{{ link.label }}</Link>
                    </li>
                </ul>
            </nav>
        </div>
        <div class="border-t border-neutre-200">
            <div class="mx-auto flex max-w-6xl flex-col gap-1 px-4 py-4 text-xs sm:flex-row sm:items-center sm:justify-between">
                <p>&copy; {{ new Date().getFullYear() }} {{ siteName }}. Tous droits réservés.</p>
                <!-- Seul emoji autorisé de l'interface, masqué aux lecteurs d'écran (lu « Fait avec amour par DevMeb ») -->
                <p v-if="credit">
                    Fait avec <span aria-hidden="true">❤️</span><span class="sr-only">amour</span> par
                    <a :href="credit.url" target="_blank" rel="noopener" :class="[linkClass, 'underline']">{{ credit.nom }}</a>
                </p>
            </div>
        </div>
    </footer>
</template>
