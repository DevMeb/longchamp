<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });

withDefaults(
    defineProps<{
        modelValue?: string;
        label: string;
        type?: string;
        error?: string | null;
        required?: boolean;
    }>(),
    { modelValue: '', type: 'text', error: null, required: false },
);

defineEmits<{ 'update:modelValue': [value: string] }>();

const errorId = useId();
</script>

<template>
    <label class="flex flex-col gap-2">
        <span class="text-xl font-bold">{{ label }}</span>
        <input
            :type="type"
            :value="modelValue"
            v-bind="$attrs"
            :required="required"
            class="min-h-15 w-full rounded-xl border-2 bg-white px-4 text-xl transition-colors duration-150"
            :class="error ? 'border-retard' : 'border-champ'"
            :aria-invalid="!!error"
            :aria-describedby="error ? errorId : undefined"
            @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)"
        >
        <span v-if="error" :id="errorId" role="alert" class="font-bold text-retard">{{ error }}</span>
    </label>
</template>
