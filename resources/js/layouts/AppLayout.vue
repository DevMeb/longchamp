<script setup lang="ts">
// Cadre commun à tous les modules : bandeau, contenu, menu (barre du bas sur téléphone, colonne à
// gauche sur ordinateur). Chaque module fournit son nom et ses liens (voir HotelLayout) ; un choix
// d'activité (Hôtel, Bar, Tabac) prendra place dans le bandeau, à côté du nom du module.
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import FerACheval from '@/components/layout/FerACheval.vue';
import Icone from '@/components/ui/Icone.vue';
import Messages from '@/components/ui/Messages.vue';
import type { NomIcone } from '@/components/ui/icones';

export interface LienMenu {
    href: string;
    texte: string;
    icone: NomIcone;
}

// formulaire : sur téléphone, pas de barre du bas, pour que le bouton principal reste visible (maquettes)
const props = defineProps<{ titre: string; activite: string; liens: LienMenu[]; formulaire?: boolean }>();

const page = usePage();
const chemin = computed(() => page.url.split('?')[0] ?? '/');

// Le lien le plus précis gagne : /hotel/factures/12 allume « Factures », pas « Accueil » (/hotel)
const actif = computed(
    () =>
        props.liens
            .filter((lien) => chemin.value === lien.href || chemin.value.startsWith(`${lien.href}/`))
            .sort((a, b) => b.href.length - a.href.length)[0]?.href,
);
</script>

<template>
    <Head :title="titre" />
    <Messages />

    <div class="flex min-h-dvh flex-col">
        <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-xl focus:bg-white focus:px-4 focus:py-3 focus:font-bold">Aller au contenu</a>

        <header class="bg-anthracite pt-[env(safe-area-inset-top)] text-white">
            <div class="flex items-center gap-2.5 px-5 py-3 font-titre uppercase">
                <FerACheval />
                <span class="text-xl font-bold tracking-wider">{{ page.props.site.name }}</span>
                <span class="h-5 w-0.5 bg-rouge" aria-hidden="true"></span>
                <span class="text-petit font-medium tracking-widest">{{ activite }}</span>
            </div>
        </header>

        <div class="flex flex-1 flex-col md:flex-row">
            <main id="contenu" class="mx-auto w-full max-w-3xl flex-1 px-4 pb-6 pt-5 md:order-2 md:px-8">
                <slot />
            </main>

            <nav
                aria-label="Menu"
                class="sticky bottom-0 auto-cols-fr grid-flow-col border-t-2 border-bordure bg-white px-1 pb-[max(env(safe-area-inset-bottom),0.5rem)] pt-1.5 md:static md:order-1 md:flex md:w-56 md:flex-col md:gap-1 md:border-r-2 md:border-t-0 md:p-3"
                :class="formulaire ? 'hidden' : 'grid'"
            >
                <Link
                    v-for="lien in liens"
                    :key="lien.href"
                    :href="lien.href"
                    :aria-current="lien.href === actif ? 'page' : undefined"
                    class="flex min-h-15 min-w-0 flex-col items-center justify-center gap-1 rounded-xl text-[min(0.9375rem,4.7vw)] font-bold transition-colors duration-150 hover:bg-fond md:flex-row md:justify-start md:gap-3 md:px-4 md:text-courant"
                    :class="lien.href === actif ? 'bg-fond text-anthracite underline decoration-rouge decoration-3 underline-offset-4' : 'text-texte-secondaire'"
                >
                    <Icone :nom="lien.icone" />
                    {{ lien.texte }}
                </Link>
            </nav>
        </div>
    </div>
</template>
