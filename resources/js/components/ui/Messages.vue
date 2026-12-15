<script setup lang="ts">
// Messages envoyés par le serveur après une action (->with('success' | 'error', …))
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Toast from '@/components/ui/Toast.vue';

const page = usePage();
const message = ref<{ ton: 'succes' | 'erreur'; texte: string } | null>(null);

watch(
    () => page.props.flash,
    (flash) => {
        if (flash.error) {
            message.value = { ton: 'erreur', texte: flash.error };
        } else if (flash.success) {
            message.value = { ton: 'succes', texte: flash.success };
        }
    },
    { immediate: true },
);
</script>

<template>
    <Toast v-if="message" :key="message.texte" :message="message.texte" :ton="message.ton" @dismiss="message = null" />
</template>
