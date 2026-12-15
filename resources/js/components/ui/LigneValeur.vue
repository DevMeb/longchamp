<script setup lang="ts">
defineProps<{ nom: string }>();
</script>

<template>
    <div class="flex justify-between gap-3"><span>{{ nom }}</span><strong class="text-right"><slot /></strong></div>
</template>
