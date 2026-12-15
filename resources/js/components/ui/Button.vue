<script setup lang="ts">
// Charte : 64 px de haut au minimum, 72 px pour l'action principale d'un écran ; toujours un mot,
// l'icône (facultative) ne remplace jamais le texte.
type Variante = 'primary' | 'secondary' | 'danger';

withDefaults(
    defineProps<{
        variant?: Variante;
        size?: 'md' | 'lg';
        type?: 'button' | 'submit';
        disabled?: boolean;
        loading?: boolean;
    }>(),
    { variant: 'primary', size: 'md', type: 'button', disabled: false, loading: false },
);

const variants: Record<Variante, string> = {
    primary: 'bg-anthracite text-white hover:bg-anthracite-fonce',
    secondary: 'border-2 border-texte bg-white text-texte hover:bg-fond',
    danger: 'bg-retard text-white hover:bg-retard-fonce',
};

const sizes: Record<'md' | 'lg', string> = {
    md: 'min-h-16 text-xl',
    lg: 'min-h-18 text-2xl',
};
</script>

<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        :aria-busy="loading"
        class="inline-flex items-center justify-center gap-3 rounded-2xl px-5 font-bold transition-colors duration-200 disabled:cursor-not-allowed disabled:opacity-60"
        :class="[variants[variant], sizes[size]]"
    >
        <span v-if="loading" class="inline-block size-6 animate-spin rounded-full border-3 border-current border-t-transparent" aria-hidden="true"></span>
        <slot v-else name="icone" />
        <slot />
    </button>
</template>
