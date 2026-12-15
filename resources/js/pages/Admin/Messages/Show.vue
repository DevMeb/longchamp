<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import type { MessageContact } from '@/types/global';

const props = defineProps<{ message: MessageContact }>();

const date = new Date(props.message.created_at).toLocaleString('fr-FR', { dateStyle: 'long', timeStyle: 'short' });

function destroy(): void {
    if (confirm('Supprimer définitivement ce message ?')) {
        router.delete(`/admin/messages/${props.message.id}`);
    }
}
</script>

<template>
    <AdminLayout :title="`Message de ${message.name}`">
        <Link href="/admin/messages" class="rounded-sm text-sm font-medium text-primary-700 hover:underline">← Tous les messages</Link>

        <article class="mt-4 rounded-md border border-neutre-200 bg-white p-6">
            <dl class="grid gap-3 text-sm sm:grid-cols-[8rem_1fr]">
                <dt class="font-semibold text-neutre-700">Reçu le</dt><dd>{{ date }}</dd>
                <dt class="font-semibold text-neutre-700">E-mail</dt><dd><a :href="`mailto:${message.email}`" class="text-primary-700 underline">{{ message.email }}</a></dd>
                <template v-if="message.phone"><dt class="font-semibold text-neutre-700">Téléphone</dt><dd>{{ message.phone }}</dd></template>
            </dl>
            <p class="mt-6 whitespace-pre-line text-neutre-900">{{ message.message }}</p>
        </article>

        <Button variant="danger" class="mt-6" @click="destroy">Supprimer le message</Button>
    </AdminLayout>
</template>
