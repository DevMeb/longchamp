<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';

const props = withDefaults(defineProps<{ message: string; ton?: 'succes' | 'erreur'; duration?: number }>(), {
    ton: 'succes',
    duration: 8000,
});

const emit = defineEmits<{ dismiss: [] }>();

let timer: ReturnType<typeof setTimeout> | undefined;

onMounted(() => {
    timer = setTimeout(() => emit('dismiss'), props.duration);
});

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div
        :role="ton === 'erreur' ? 'alert' : 'status'"
        class="fixed inset-x-4 top-4 z-50 mx-auto flex max-w-xl items-center gap-3 rounded-2xl px-5 py-3 font-bold text-white shadow-lg"
        :class="ton === 'erreur' ? 'bg-retard' : 'bg-ajour'"
    >
        <span class="flex-1">{{ message }}</span>
        <button type="button" class="min-h-12 rounded-xl px-3 underline underline-offset-4" @click="emit('dismiss')">Fermer</button>
    </div>
</template>
