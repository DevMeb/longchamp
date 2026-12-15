<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import Toast from '@/components/ui/Toast.vue';

defineProps<{ title: string }>();

const page = usePage();
const siteName = computed(() => page.props.site?.name);
const toast = ref<string | null>(null);
watch(() => page.props.flash?.success, (m) => { if (m) toast.value = m; }, { immediate: true });

const focusRing = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2';
</script>

<template>
    <Head :title="`${title} — Administration`" />
    <Toast v-if="toast" :message="toast" @dismiss="toast = null" />

    <div class="min-h-screen bg-neutre-50 text-neutre-900">
        <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-sm focus:bg-white focus:px-4 focus:py-2 focus:ring-2 focus:ring-primary-600">Aller au contenu</a>
        <header class="border-b border-neutre-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
                <div class="flex items-center gap-6">
                    <span class="font-bold">{{ siteName }} <span class="font-normal text-neutre-600">— administration</span></span>
                    <nav aria-label="Navigation de l'administration">
                        <Link href="/admin/messages" class="rounded-sm font-medium text-neutre-700 hover:text-neutre-900" :class="focusRing">Messages</Link>
                    </nav>
                </div>
                <div class="flex items-center gap-4 text-sm">
                    <a href="/" class="rounded-sm text-neutre-700 hover:text-neutre-900" :class="focusRing">Voir le site</a>
                    <Link href="/logout" method="post" as="button" class="rounded-sm font-medium text-primary-700 hover:underline" :class="focusRing">Se déconnecter</Link>
                </div>
            </div>
        </header>
        <main id="contenu" class="mx-auto max-w-6xl px-4 py-10">
            <h1 class="text-2xl font-bold">{{ title }}</h1>
            <div class="mt-6">
                <slot />
            </div>
        </main>
    </div>
</template>
