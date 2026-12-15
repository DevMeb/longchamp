<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });

withDefaults(
    defineProps<{
        modelValue?: string;
        label: string;
        error?: string | null;
        required?: boolean;
        rows?: number;
    }>(),
    { modelValue: '', error: null, required: false, rows: 5 },
);

defineEmits<{ 'update:modelValue': [value: string] }>();

const errorId = useId();
</script>

<template>
    <label class="block">
        <span class="text-sm font-medium text-neutre-700">{{ label }}<span v-if="required" class="text-red-600" aria-hidden="true"> *</span></span>
        <textarea
            :value="modelValue"
            v-bind="$attrs"
            :required="required"
            :rows="rows"
            class="mt-1 block w-full rounded-sm border px-3 py-2 text-neutre-900 shadow-sm transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-primary-600"
            :class="error ? 'border-red-400' : 'border-neutre-500'"
            :aria-invalid="!!error"
            :aria-describedby="error ? errorId : undefined"
            @input="$emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
        ></textarea>
        <span v-if="error" :id="errorId" class="mt-1 block text-sm text-red-600">{{ error }}</span>
    </label>
</template>
