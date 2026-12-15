<script setup lang="ts">
import { onMounted, onBeforeUnmount } from 'vue';

const props = withDefaults(defineProps<{ message: string; duration?: number }>(), { duration: 5000 });

const emit = defineEmits<{ dismiss: [] }>();

let timer: ReturnType<typeof setTimeout> | undefined;

onMounted(() => {
    timer = setTimeout(() => emit('dismiss'), props.duration);
});

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div
        role="status"
        class="fixed inset-x-4 top-4 z-50 mx-auto flex w-fit max-w-full sm:inset-x-0 items-center rounded-sm border-l-4 border-primary-500 bg-neutre-900 px-4 py-3 text-white shadow-lg"
    >
        {{ message }}
        <button type="button" class="ml-3 rounded-sm text-white/80 transition-colors duration-150 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white" aria-label="Fermer" @click="emit('dismiss')"><span aria-hidden="true">×</span></button>
    </div>
</template>
