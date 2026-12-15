<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const mobileOpen = ref(false);
const menuButton = ref<HTMLButtonElement | null>(null);
const page = usePage();
const siteName = computed(() => page.props.site?.name);

// À ADAPTER : liens de navigation du projet
const links = [
    { href: '/', label: 'Accueil' },
    { href: '/exemple', label: 'Exemple' },
    { href: '/contact', label: 'Contact' },
];

const currentPath = computed(() => page.url.split('?')[0] ?? '/');

function isActive(href: string): boolean {
    return href === '/' ? currentPath.value === '/' : currentPath.value.startsWith(href);
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && mobileOpen.value) {
        mobileOpen.value = false;
        menuButton.value?.focus();
    }
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));

const focusRing = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2';
</script>

<template>
    <header class="border-b border-neutre-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4">
            <Link href="/" class="rounded-sm text-lg font-bold text-neutre-900" :class="focusRing">{{ siteName }}</Link>

            <nav aria-label="Navigation principale" class="hidden items-center gap-7 md:flex">
                <Link
                    v-for="link in links"
                    :key="link.href"
                    :href="link.href"
                    :aria-current="isActive(link.href) ? 'page' : undefined"
                    class="rounded-sm font-medium transition-colors duration-150"
                    :class="[focusRing, isActive(link.href) ? 'text-primary-700 underline decoration-2 underline-offset-8' : 'text-neutre-700 hover:text-neutre-900']"
                >
                    {{ link.label }}
                </Link>
            </nav>

            <button
                ref="menuButton"
                type="button"
                class="rounded-sm p-2 text-neutre-900 transition-colors duration-150 hover:text-primary-700 md:hidden"
                :class="focusRing"
                :aria-label="mobileOpen ? 'Fermer le menu' : 'Ouvrir le menu'"
                :aria-expanded="mobileOpen"
                aria-controls="menu-mobile"
                @click="mobileOpen = !mobileOpen"
            >
                <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <path v-if="mobileOpen" d="M6 6l12 12M18 6L6 18" />
                    <path v-else d="M4 7h16M4 12h16M4 17h16" />
                </svg>
            </button>
        </div>

        <nav v-if="mobileOpen" id="menu-mobile" aria-label="Navigation mobile" class="space-y-1 border-t border-neutre-200 px-4 py-4 md:hidden">
            <Link
                v-for="link in links"
                :key="link.href"
                :href="link.href"
                :aria-current="isActive(link.href) ? 'page' : undefined"
                class="block rounded-sm px-2 py-3 text-base font-medium transition-colors duration-150"
                :class="[focusRing, isActive(link.href) ? 'text-primary-700 underline decoration-2 underline-offset-8' : 'text-neutre-700 hover:text-neutre-900']"
                @click="mobileOpen = false"
            >
                {{ link.label }}
            </Link>
        </nav>
    </header>
</template>
