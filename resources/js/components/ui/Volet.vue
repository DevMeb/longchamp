<script setup lang="ts">
// Section repliable de la fiche. Une seule ouverte à la fois : même `groupe` (attribut name de <details>).
import Icone from '@/components/ui/Icone.vue';
import type { NomIcone } from '@/components/ui/icones';

defineProps<{ titre: string; detail?: string | null; icone: NomIcone; groupe: string }>();
</script>

<template>
    <details :name="groupe" class="group overflow-hidden rounded-2xl border-2 border-bordure bg-white">
        <summary class="flex min-h-18 cursor-pointer list-none items-center gap-3 px-4 py-3 -outline-offset-3 transition-colors duration-150 hover:bg-fond [&::-webkit-details-marker]:hidden">
            <Icone :nom="icone" />
            <span class="flex min-w-0 flex-1 flex-col">
                <span class="text-xl font-bold">{{ titre }}</span>
                <span v-if="detail" class="text-petit text-texte-secondaire">{{ detail }}</span>
            </span>
            <Icone nom="bas" class="transition-transform duration-200 group-open:rotate-180" />
        </summary>
        <div class="flex flex-col gap-2.5 border-t-2 border-bordure p-4"><slot /></div>
    </details>
</template>
